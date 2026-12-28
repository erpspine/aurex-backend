<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\BulkSmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use RuntimeException;

class SmsController extends Controller
{
    /** Placeholders allowed in member messages, filled per recipient. */
    private const PLACEHOLDERS = ['{name}', '{first_name}', '{expiry_date}', '{plan}'];

    public function __construct(private readonly BulkSmsService $sms)
    {
    }

    /**
     * POST /api/sms/send
     * Same message to one or many numbers.
     * Body: { "to": "0712345678" | ["0712...", "+255754..."], "message": "...", "sender_id": "AUREX" }
     */
    public function send(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'to' => ['required'],
            'to.*' => ['string', 'max:30'],
            'message' => ['required', 'string', 'max:4000'],
            'sender_id' => ['nullable', 'string', 'max:11'],
        ]);

        $recipients = array_values(array_filter(
            (array) $validated['to'],
            static fn ($value) => is_string($value) && trim($value) !== ''
        ));

        if ($recipients === []) {
            return response()->json(['message' => 'At least one recipient is required.'], 422);
        }

        return $this->respond($request, 'send', fn () => $this->sms->sendBulk(
            $recipients,
            $validated['message'],
            $validated['sender_id'] ?? null,
        ));
    }

    /**
     * POST /api/sms/send-multi
     * Different message per number.
     * Body: { "messages": [ { "to": "0712...", "text": "..." }, ... ], "sender_id": "AUREX" }
     */
    public function sendMulti(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:5000'],
            'messages.*.to' => ['required', 'string', 'max:30'],
            'messages.*.text' => ['required', 'string', 'max:4000'],
            'sender_id' => ['nullable', 'string', 'max:11'],
        ]);

        return $this->respond($request, 'send-multi', fn () => $this->sms->sendMulti(
            $validated['messages'],
            $validated['sender_id'] ?? null,
        ));
    }

    /**
     * POST /api/sms/send-to-members
     * Message to members picked by filter. Supports {name}, {first_name}, {expiry_date}, {plan}.
     * Body: { "message": "Hi {first_name} ...", "membership_status": "Active", "membership_plan_id": "...",
     *         "member_ids": ["uuid", ...], "sender_id": "AUREX" }
     */
    public function sendToMembers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'membership_status' => ['nullable', Rule::in(['Active', 'Expired', 'Pending', 'all'])],
            'membership_plan_id' => ['nullable', 'string'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['string'],
            'sender_id' => ['nullable', 'string', 'max:11'],
        ]);

        $members = Member::query()
            ->with('membershipPlan:id,name')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->when(
                ($validated['membership_status'] ?? 'all') !== 'all',
                fn ($q) => $q->where('membership_status', $validated['membership_status'])
            )
            ->when($validated['membership_plan_id'] ?? null, fn ($q, $planId) => $q->where('membership_plan_id', $planId))
            ->when($validated['member_ids'] ?? null, fn ($q, $ids) => $q->whereIn('id', $ids))
            ->get(['id', 'full_name', 'phone', 'expiry_date', 'membership_plan_id']);

        if ($members->isEmpty()) {
            return response()->json(['message' => 'No members with a phone number match these filters.'], 422);
        }

        $template = $validated['message'];
        $senderId = $validated['sender_id'] ?? null;
        $personalised = str_replace(self::PLACEHOLDERS, '', $template) !== $template;

        return $this->respond($request, 'send-to-members', function () use ($members, $template, $senderId, $personalised) {
            if (! $personalised) {
                return $this->sms->sendBulk($members->pluck('phone')->all(), $template, $senderId);
            }

            $messages = $members->map(fn (Member $member) => [
                'to' => (string) $member->phone,
                'text' => str_replace(self::PLACEHOLDERS, [
                    (string) $member->full_name,
                    strtok((string) $member->full_name, ' ') ?: (string) $member->full_name,
                    $member->expiry_date?->format('d M Y') ?? '',
                    (string) ($member->membershipPlan?->name ?? ''),
                ], $template),
            ])->all();

            return $this->sms->sendMulti($messages, $senderId);
        });
    }

    /** GET /api/sms/balance */
    public function balance(): JsonResponse
    {
        try {
            return response()->json($this->sms->getBalance());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    /** GET /api/sms/reports?message_id=...  or  ?sent_since=2026-12-01&sent_until=2026-12-19 */
    public function reports(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message_id' => ['nullable', 'string', 'max:100'],
            'sent_since' => ['nullable', 'date_format:Y-m-d'],
            'sent_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:sent_since'],
        ]);

        try {
            return response()->json($this->sms->getDeliveryReports(
                $validated['message_id'] ?? null,
                $validated['sent_since'] ?? null,
                $validated['sent_until'] ?? null,
            ));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    /**
     * Run a send and shape the response: 200 if anything went out,
     * 422 if no number was valid, 502 if every batch failed.
     *
     * @param  callable(): array<string, mixed>  $send
     */
    private function respond(Request $request, string $action, callable $send): JsonResponse
    {
        try {
            $summary = $send();
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        Log::info('Bulk SMS '.$action, [
            'user_id' => $request->user()?->id,
            'requested' => $summary['requested'],
            'sent' => $summary['sent'],
            'failed' => $summary['failed'],
            'invalid' => count($summary['invalid']),
        ]);

        if ($summary['valid'] === 0) {
            return response()->json(['message' => 'No valid phone numbers to send to.'] + $summary, 422);
        }

        if ($summary['sent'] === 0) {
            return response()->json(['message' => 'SMS sending failed.'] + $summary, 502);
        }

        $message = $summary['failed'] > 0 || $summary['invalid'] !== []
            ? sprintf('SMS sent to %d of %d recipients.', $summary['sent'], $summary['requested'])
            : sprintf('SMS sent to %d recipients.', $summary['sent']);

        return response()->json(['message' => $message] + $summary);
    }
}
