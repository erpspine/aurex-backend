<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Member;
use App\Models\User;
use App\Services\BulkSmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BulkSmsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.bulk_sms.base_url' => 'https://sms.test',
            'services.bulk_sms.username' => 'user',
            'services.bulk_sms.password' => 'pass',
            'services.bulk_sms.sender_id' => 'AUREX',
            'services.bulk_sms.test_mode' => false,
            'services.bulk_sms.chunk_size' => 2,
        ]);
    }

    private function staffHeaders(): array
    {
        $user = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '0712000000',
            'role' => 'Admin', 'user_type' => 'Staff', 'status' => 'Active',
            'password' => bcrypt('secret123'),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        ApiToken::create([
            'user_id' => $user->id, 'name' => 'Test', 'token_type' => 'dashboard',
            'token_hash' => hash('sha256', 'sms-token'), 'scopes' => ['dashboard'],
        ]);

        return ['Authorization' => 'Bearer sms-token'];
    }

    public function test_phone_numbers_are_normalised(): void
    {
        $sms = app(BulkSmsService::class);

        $this->assertSame('255712345678', $sms->normalizePhone('0712 345 678'));
        $this->assertSame('255712345678', $sms->normalizePhone('+255-712-345-678'));
        $this->assertSame('255712345678', $sms->normalizePhone('712345678'));
        $this->assertSame('255712345678', $sms->normalizePhone('00255712345678'));
        $this->assertSame('', $sms->normalizePhone('12'));
        $this->assertSame('', $sms->normalizePhone('abc'));
    }

    public function test_bulk_send_dedupes_batches_and_reports_invalid_numbers(): void
    {
        Http::fake(['sms.test/*' => Http::response(['messages' => [['messageId' => 1]]])]);

        $this->postJson('/api/sms/send', [
            'to' => ['0712345678', '+255712345678', '0754000001', '0754000002', 'bad'],
            'message' => 'Gym closes early today.',
        ], $this->staffHeaders())
            ->assertOk()
            ->assertJson(['requested' => 5, 'valid' => 3, 'sent' => 3, 'failed' => 0, 'invalid' => ['bad']])
            ->assertJsonCount(2, 'batches');

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://sms.test/api/sms/v1/text/single'
            && $r['from'] === 'AUREX'
            && $r['to'] === ['255712345678', '255754000001']);
    }

    public function test_a_failed_batch_does_not_stop_the_others(): void
    {
        Http::fakeSequence('sms.test/*')
            ->push(['error' => 'Insufficient balance'], 402)
            ->push(['messages' => []]);

        $this->postJson('/api/sms/send', [
            'to' => ['0712000001', '0712000002', '0712000003'],
            'message' => 'Hello',
        ], $this->staffHeaders())
            ->assertOk()
            ->assertJson(['sent' => 1, 'failed' => 2, 'message' => 'SMS sent to 1 of 3 recipients.']);
    }

    public function test_all_batches_failing_returns_502(): void
    {
        Http::fake(['sms.test/*' => Http::response(['message' => 'Unauthorized'], 401)]);

        $this->postJson('/api/sms/send', ['to' => '0712000001', 'message' => 'Hi'], $this->staffHeaders())
            ->assertStatus(502);
    }

    public function test_send_to_members_personalises_placeholders(): void
    {
        Http::fake(['sms.test/*' => Http::response(['messages' => []])]);

        Member::create(['full_name' => 'Asha Mollel', 'phone' => '0712000001', 'membership_status' => 'Active', 'expiry_date' => '2026-12-31']);
        Member::create(['full_name' => 'Juma Said', 'phone' => '0712000002', 'membership_status' => 'Expired', 'expiry_date' => '2026-11-01']);

        $this->postJson('/api/sms/send-to-members', [
            'message' => 'Hi {first_name}, your plan ends {expiry_date}.',
            'membership_status' => 'Active',
        ], $this->staffHeaders())
            ->assertOk()
            ->assertJson(['requested' => 1, 'sent' => 1]);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://sms.test/api/sms/v1/text/multi'
            && $r['messages'] === [['from' => 'AUREX', 'to' => '255712000001', 'text' => 'Hi Asha, your plan ends 31 Dec 2026.']]);
    }

    public function test_balance_and_reports_proxy_the_gateway(): void
    {
        Http::fake([
            'sms.test/api/sms/v1/balance' => Http::response(['sms_balance' => 420]),
            'sms.test/api/sms/v1/reports*' => Http::response(['results' => []]),
        ]);
        $headers = $this->staffHeaders();

        $this->getJson('/api/sms/balance', $headers)->assertOk()->assertJson(['sms_balance' => 420]);
        $this->getJson('/api/sms/reports?message_id=abc', $headers)->assertOk();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/reports?messageId=abc'));
    }

    public function test_test_mode_uses_the_sandbox_endpoint(): void
    {
        config(['services.bulk_sms.test_mode' => true]);
        Http::fake(['sms.test/*' => Http::response([])]);

        $this->postJson('/api/sms/send', ['to' => '0712000001', 'message' => 'Hi'], $this->staffHeaders())->assertOk();

        Http::assertSent(fn (Request $r) => $r->url() === 'https://sms.test/api/sms/v1/test/text/single');
    }
}
