<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminInstructionController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CommunicationController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DepartmentNoteController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProductionNoteController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\ScheduleRemarkController;
use App\Http\Controllers\StaffController;
use App\Support\BoardSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store']);
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:5,1');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/profiles/{user}/avatar', [ProfileController::class, 'avatar'])->name('profile.avatar');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile/password', [PasswordController::class, 'update'])->name('profile.password');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
});
Route::middleware(['auth', 'approved'])->group(function () {
    Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard');
    Route::post('/admin/instructions', [AdminInstructionController::class, 'store'])->middleware('throttle:20,1')->name('instructions.store');
    Route::post('/instructions/{instruction}/{department}/complete', [AdminInstructionController::class, 'complete'])->whereIn('department', ['production', 'operations', 'sales'])->middleware('throttle:30,1')->name('instructions.complete');
    Route::post('/notifications/subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:30,1')->name('push.store');
    Route::delete('/notifications/subscriptions', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:30,1')->name('push.destroy');
    Route::post('/broadcasting/auth', function (Request $request): array {
        $request->validate(['channel_name' => 'required|string|max:100', 'socket_id' => ['required', 'regex:/^\d+\.\d+$/']]);

        return Broadcast::connection('reverb')->auth($request);
    })->middleware('throttle:120,1')->name('broadcasting.auth');
    Route::get('/', [BoardController::class, 'index'])->name('board');
    Route::post('/schedule/{department}/remarks', [ScheduleRemarkController::class, 'store'])->whereIn('department', ['production', 'operations', 'sales'])->middleware('throttle:20,1')->name('schedule.remarks');
    Route::post('/departments/{department}/notes', [DepartmentNoteController::class, 'store'])->whereIn('department', ['production', 'sales', 'operations'])->middleware('throttle:20,1')->name('department.notes');
    Route::post('/production/notes', [ProductionNoteController::class, 'store'])->middleware('throttle:20,1')->name('production.notes');
    Route::get('/sales/analytics', [BoardController::class, 'analytics'])->name('sales.analytics');
    Route::get('/production', [BoardController::class, 'index'])->name('production');
    Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('/staff/{department}/members', [StaffController::class, 'store'])->whereIn('department', array_keys(BoardSchema::departments()))->name('staff.store');
    Route::put('/staff/members/{staffMember}', [StaffController::class, 'update'])->name('staff.member.update');
    Route::put('/staff/{department}', [BoardController::class, 'staff'])->whereIn('department', ['production', 'operations', 'sales'])->name('staff.update');
    Route::put('/boards/{date}/metadata', [BoardController::class, 'metadata'])->name('board.metadata');
    Route::put('/boards/{date}/{department}/schedule', [BoardController::class, 'schedule'])->whereIn('department', ['production', 'operations', 'sales'])->name('board.schedule');
    Route::put('/boards/{date}/{department}', [BoardController::class, 'update'])->whereIn('department', ['production', 'operations', 'sales'])->name('board.update');
    Route::get('/admin/users', [AdminUserController::class, 'index'])->name('admin.users');
    Route::put('/admin/users/{user}', [AdminUserController::class, 'update'])->name('admin.users.update');
    Route::get('/departments/{department}/discussion', [CommentController::class, 'index'])->whereIn('department', array_keys(BoardSchema::departments()))->name('comments.index');
    Route::post('/departments/{department}/comments', [CommentController::class, 'store'])->whereIn('department', array_keys(BoardSchema::departments()))->name('comments.store');
    Route::get('/comments/{comment}', [CommentController::class, 'show'])->name('comments.show');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/count', [NotificationController::class, 'count'])->name('notifications.count');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::post('/communication/presence', [CommunicationController::class, 'presence'])->middleware('throttle:30,1')->name('communication.presence');
    Route::get('/calls', [CommunicationController::class, 'index'])->name('calls.index');
    Route::get('/calls/history', [CommunicationController::class, 'history'])->name('calls.history');
    Route::get('/calls/config', [CommunicationController::class, 'configuration'])->middleware('throttle:60,1')->name('calls.config');
    Route::post('/calls', [CommunicationController::class, 'store'])->middleware('throttle:10,1')->name('calls.store');
    Route::get('/calls/{voiceCall}', [CommunicationController::class, 'show'])->name('calls.show');
    Route::patch('/calls/{voiceCall}', [CommunicationController::class, 'update'])->middleware('throttle:30,1')->name('calls.update');
    Route::post('/calls/{voiceCall}/signals', [CommunicationController::class, 'signal'])->middleware('throttle:120,1')->name('calls.signal');
    Route::post('/calls/{voiceCall}/descriptions', [CommunicationController::class, 'description'])->middleware('throttle:60,1')->name('calls.description');
    Route::get('/messages', [ConversationController::class, 'index'])->name('conversations.index');
    Route::post('/messages', [ConversationController::class, 'store'])->name('conversations.store');
    Route::get('/messages/inbox', [ConversationController::class, 'inbox'])->name('conversations.inbox');
    Route::get('/messages/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
    Route::get('/messages/{conversation}/updates', [ConversationController::class, 'messages'])->name('conversations.messages');
    Route::post('/messages/{conversation}', [MessageController::class, 'store'])->middleware('throttle:60,1')->name('messages.store');
    Route::get('/attachments/{attachment}', [MessageController::class, 'attachment'])->name('attachments.show');
});
