<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AppBannerController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\BodyPartController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DietPlanController;
use App\Http\Controllers\Api\EquipmentController;
use App\Http\Controllers\Api\ApiTokenController;
use App\Http\Controllers\Api\ExerciseController;
use App\Http\Controllers\Api\GymClassController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\MemberServiceUsageController;
use App\Http\Controllers\Api\MembershipPlanController;
use App\Http\Controllers\Api\MobileAppController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\SmsController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\TrainerController;
use App\Http\Controllers\Api\TurnstileController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WorkoutController;
use App\Http\Controllers\Api\WorkoutLevelController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1,login');
Route::post('/password/forgot', [\App\Http\Controllers\Api\PasswordResetController::class, 'send'])->middleware('throttle:5,1,password-send');
Route::post('/password/verify', [\App\Http\Controllers\Api\PasswordResetController::class, 'verify'])->middleware('throttle:10,1,password-verify');
Route::post('/password/reset', [\App\Http\Controllers\Api\PasswordResetController::class, 'reset'])->middleware('throttle:10,1,password-reset');
Route::post('/register', [\App\Http\Controllers\Api\RegistrationController::class, 'register'])->middleware('throttle:5,1,register');
Route::post('/email/verify', [\App\Http\Controllers\Api\RegistrationController::class, 'verify'])->middleware('throttle:10,1,verify');
Route::post('/email/resend', [\App\Http\Controllers\Api\RegistrationController::class, 'resend'])->middleware('throttle:5,1,resend');

Route::middleware('api.token')->group(function () {
    Route::get('/api-tokens', [ApiTokenController::class, 'index']);
    Route::post('/api-tokens', [ApiTokenController::class, 'store']);
    Route::delete('/api-tokens/{apiToken}', [ApiTokenController::class, 'destroy']);
    Route::get('/sync/members', [SyncController::class, 'members']);
    Route::post('/sync/attendance', [SyncController::class, 'attendance']);
    Route::post('/sync/cards/status', [SyncController::class, 'cardStatus']);
    Route::get('/sync/commands', [TurnstileController::class, 'pending']);
    Route::post('/sync/commands/{turnstileCommand}/ack', [TurnstileController::class, 'acknowledge']);
    Route::post('/turnstile/commands', [TurnstileController::class, 'store']);
    Route::get('/turnstile/latest-card', [TurnstileController::class, 'latestCard']);
    Route::post('/turnstile/cards/push', [TurnstileController::class, 'pushCard']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/profile/photo', [AuthController::class, 'updateProfilePhoto']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::prefix('sms')->controller(SmsController::class)->group(function () {
        Route::post('/send', 'send')->middleware('throttle:30,1,sms-send');
        Route::post('/send-multi', 'sendMulti')->middleware('throttle:30,1,sms-send');
        Route::post('/send-to-members', 'sendToMembers')->middleware('throttle:10,1,sms-members');
        Route::get('/balance', 'balance');
        Route::get('/reports', 'reports');
    });
    Route::post('/change-password', [AuthController::class, 'changePassword']);
    Route::prefix('activity')->controller(\App\Http\Controllers\Api\MemberActivityController::class)->group(function () {
        Route::get('/workouts', 'workouts');
        Route::post('/workouts', 'storeWorkout');
        Route::get('/food', 'food');
        Route::post('/food', 'storeFood');
        Route::delete('/food/{foodEntry}', 'destroyFood');
        Route::get('/water', 'water');
        Route::put('/water/{date}', 'updateWater');
        Route::get('/diet-preferences', 'dietPreferences');
        Route::put('/diet-preferences', 'updateDietPreferences');
    });
    Route::get('/dashboard', [DashboardController::class, 'show']);
    Route::get('/settings', [SettingController::class, 'show']);
    Route::put('/settings', [SettingController::class, 'update']);
    Route::get('/membership-plans', [MembershipPlanController::class, 'index']);
    Route::post('/membership-plans', [MembershipPlanController::class, 'store']);
    Route::get('/membership-plans/{membershipPlan}', [MembershipPlanController::class, 'show']);
    Route::put('/membership-plans/{membershipPlan}', [MembershipPlanController::class, 'update']);
    Route::delete('/membership-plans/{membershipPlan}', [MembershipPlanController::class, 'destroy']);
    Route::get('/members', [MemberController::class, 'index']);
    Route::post('/members', [MemberController::class, 'store']);
    Route::get('/members/{member}', [MemberController::class, 'show']);
    Route::put('/members/{member}', [MemberController::class, 'update']);
    Route::put('/members/{member}/card', [MemberController::class, 'updateCard']);
    Route::post('/members/{member}/send-expiry-reminder', [MemberController::class, 'sendExpiryReminder']);
    Route::delete('/members/{member}', [MemberController::class, 'destroy']);
    Route::get('/member-service-usages', [MemberServiceUsageController::class, 'index']);
    Route::post('/member-service-usages', [MemberServiceUsageController::class, 'store']);
    Route::post('/member-service-usages/consume', [MemberServiceUsageController::class, 'consume']);
    Route::get('/payments', [PaymentController::class, 'index']);
    Route::post('/payments', [PaymentController::class, 'store']);
    Route::get('/payments/{payment}', [PaymentController::class, 'show']);
    Route::delete('/payments/{payment}', [PaymentController::class, 'destroy']);
    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/reports/membership-reminders', [ReportController::class, 'membershipReminders']);
    Route::get('/attendance', [AttendanceController::class, 'index']);
    Route::post('/attendance', [AttendanceController::class, 'store']);
    Route::post('/attendance/{attendance}/checkout', [AttendanceController::class, 'checkout']);
    Route::get('/attendance-members', [AttendanceController::class, 'members']);
    Route::get('/equipment', [EquipmentController::class, 'index']);
    Route::post('/equipment', [EquipmentController::class, 'store']);
    Route::get('/equipment/{equipment}', [EquipmentController::class, 'show']);
    Route::put('/equipment/{equipment}', [EquipmentController::class, 'update']);
    Route::delete('/equipment/{equipment}', [EquipmentController::class, 'destroy']);
    Route::get('/body-parts', [BodyPartController::class, 'index']);
    Route::post('/body-parts', [BodyPartController::class, 'store']);
    Route::get('/body-parts/{bodyPart}', [BodyPartController::class, 'show']);
    Route::put('/body-parts/{bodyPart}', [BodyPartController::class, 'update']);
    Route::delete('/body-parts/{bodyPart}', [BodyPartController::class, 'destroy']);
    Route::get('/exercises', [ExerciseController::class, 'index']);
    Route::post('/exercises', [ExerciseController::class, 'store']);
    Route::get('/exercises/{exercise}', [ExerciseController::class, 'show']);
    Route::put('/exercises/{exercise}', [ExerciseController::class, 'update']);
    Route::delete('/exercises/{exercise}', [ExerciseController::class, 'destroy']);
    Route::get('/workout-levels', [WorkoutLevelController::class, 'index']);
    Route::post('/workout-levels', [WorkoutLevelController::class, 'store']);
    Route::get('/workout-levels/{workoutLevel}', [WorkoutLevelController::class, 'show']);
    Route::put('/workout-levels/{workoutLevel}', [WorkoutLevelController::class, 'update']);
    Route::delete('/workout-levels/{workoutLevel}', [WorkoutLevelController::class, 'destroy']);
    Route::get('/workouts', [WorkoutController::class, 'index']);
    Route::post('/workouts', [WorkoutController::class, 'store']);
    Route::get('/workouts/{workout}', [WorkoutController::class, 'show']);
    Route::put('/workouts/{workout}', [WorkoutController::class, 'update']);
    Route::delete('/workouts/{workout}', [WorkoutController::class, 'destroy']);
    Route::get('/mobile-app', [MobileAppController::class, 'show']);
    Route::get('/app-banners', [AppBannerController::class, 'index']);
    Route::post('/app-banners', [AppBannerController::class, 'store']);
    Route::get('/app-banners/{appBanner}', [AppBannerController::class, 'show']);
    Route::put('/app-banners/{appBanner}', [AppBannerController::class, 'update']);
    Route::delete('/app-banners/{appBanner}', [AppBannerController::class, 'destroy']);
    Route::get('/diet-plans', [DietPlanController::class, 'index']);
    Route::post('/diet-plans', [DietPlanController::class, 'store']);
    Route::get('/diet-plans/{dietPlan}', [DietPlanController::class, 'show']);
    Route::put('/diet-plans/{dietPlan}', [DietPlanController::class, 'update']);
    Route::delete('/diet-plans/{dietPlan}', [DietPlanController::class, 'destroy']);
    Route::get('/classes', [GymClassController::class, 'index']);
    Route::post('/classes', [GymClassController::class, 'store']);
    Route::get('/classes/{class}', [GymClassController::class, 'show']);
    Route::put('/classes/{class}', [GymClassController::class, 'update']);
    Route::delete('/classes/{class}', [GymClassController::class, 'destroy']);
    Route::get('/trainers', [TrainerController::class, 'index']);
    Route::post('/trainers', [TrainerController::class, 'store']);
    Route::get('/trainers/{trainer}', [TrainerController::class, 'show']);
    Route::put('/trainers/{trainer}', [TrainerController::class, 'update']);
    Route::delete('/trainers/{trainer}', [TrainerController::class, 'destroy']);
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::get('/users/{user}', [UserController::class, 'show']);
    Route::put('/users/{user}', [UserController::class, 'update']);
    Route::delete('/users/{user}', [UserController::class, 'destroy']);
    Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword']);
});


// Read-only acknowledgement lookup for an authenticated command requester.
Route::get('/turnstile/commands/{commandId}', function (\Illuminate\Http\Request $request, string $commandId) {
    $command = \App\Models\TurnstileCommand::query()
        ->whereKey($commandId)
        ->where('requested_by', $request->user()->id)
        ->whereIn('type', ['open_gate', 'open_exit'])
        ->firstOrFail();

    return response()->json([
        'command' => [
            'id' => $command->id,
            'type' => $command->type,
            'agent_id' => $command->agent_id,
            'status' => $command->status,
            'completed_at' => $command->completed_at?->toISOString(),
        ],
    ])->header('Cache-Control', 'no-store');
})->whereUuid('commandId')->middleware('api.token');


// Deliberately separate from the entry endpoint: older servers/agents must not
// accidentally interpret an exit request as an entrance opening.
Route::post('/turnstile/exit-commands', function (\Illuminate\Http\Request $request) {
    $data = $request->validate([
        'agent_id' => ['required', 'string', 'max:100'],
        'reason' => ['nullable', 'string', 'max:255'],
    ]);

    $command = \App\Models\TurnstileCommand::create([
        ...$data,
        'type' => 'open_exit',
        'requested_by' => $request->user()->id,
        'status' => 'Pending',
        'expires_at' => now()->addMinutes(2),
    ]);

    return response()->json([
        'message' => 'Remote exit command queued.',
        'command' => $command,
    ], 201);
})->middleware('api.token');
