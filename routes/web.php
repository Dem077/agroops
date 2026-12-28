<?php

use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\StaffController;
use App\Support\BoardSchema;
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
    Route::get('/', [BoardController::class, 'index'])->name('board');
    Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('/staff/{department}/members', [StaffController::class, 'store'])->whereIn('department', array_keys(BoardSchema::departments()))->name('staff.store');
    Route::put('/staff/members/{staffMember}', [StaffController::class, 'update'])->name('staff.member.update');
    Route::put('/staff/{department}', [BoardController::class, 'staff'])->whereIn('department', ['production', 'operations', 'sales'])->name('staff.update');
    Route::put('/boards/{date}/metadata', [BoardController::class, 'metadata'])->name('board.metadata');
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
    Route::get('/messages', [ConversationController::class, 'index'])->name('conversations.index');
    Route::post('/messages', [ConversationController::class, 'store'])->name('conversations.store');
    Route::get('/messages/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
    Route::get('/messages/{conversation}/updates', [ConversationController::class, 'messages'])->name('conversations.messages');
    Route::post('/messages/{conversation}', [MessageController::class, 'store'])->middleware('throttle:60,1')->name('messages.store');
    Route::get('/attachments/{attachment}', [MessageController::class, 'attachment'])->name('attachments.show');
});
