<?php

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\TicketAttachmentController;
use App\Http\Controllers\TicketCommentController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketWatcherController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:helpdesk-login')->name('login.store');
});

Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware('helpdesk.auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/activities', [ActivityController::class, 'index'])->name('activities.index');
    Route::get('/activities/poll', [ActivityController::class, 'poll'])->name('activities.poll');
    Route::post('/activities/mark-all-read', [ActivityController::class, 'markAllRead'])->name('activities.mark-all-read');
    Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/{ticket}/edit', [TicketController::class, 'edit'])->name('tickets.edit');
    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::get('/ticket-attachments/{attachment}/preview', [TicketAttachmentController::class, 'preview'])->name('ticket-attachments.preview');
    Route::get('/ticket-attachments/{attachment}/download', [TicketAttachmentController::class, 'download'])->name('ticket-attachments.download');
    Route::get('/announcements/active', [AnnouncementController::class, 'active'])->name('announcements.active');
    Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('/announcements/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('announcements.edit');
    Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
    Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::patch('/announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
    Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    Route::post('/tickets/{ticket}/comments', [TicketCommentController::class, 'store'])->name('tickets.comments.store');
    Route::post('/tickets/{ticket}/internal-notes', [TicketCommentController::class, 'storeInternal'])->name('tickets.internal-notes.store');
    Route::post('/tickets/{ticket}/watchers', [TicketWatcherController::class, 'store'])->name('tickets.watchers.store');
    Route::patch('/tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
    Route::patch('/tickets/{ticket}/assignee', [TicketController::class, 'updateAssignee'])->name('tickets.assignee.update');
    Route::patch('/tickets/{ticket}/archive', [TicketController::class, 'archive'])->name('tickets.archive');
    Route::patch('/tickets/{ticket}/category', [TicketController::class, 'updateCategory'])->name('tickets.category.update');
    Route::patch('/tickets/{ticket}/confirm-resolution', [TicketController::class, 'confirmResolution'])->name('tickets.confirm-resolution');
    Route::patch('/tickets/{ticket}/pin', [TicketController::class, 'updatePin'])->name('tickets.pin.update');
    Route::patch('/tickets/{ticket}/priority', [TicketController::class, 'updatePriority'])->name('tickets.priority.update');
    Route::patch('/tickets/{ticket}/requester', [TicketController::class, 'updateRequester'])->name('tickets.requester.update');
    Route::patch('/tickets/{ticket}/report-problem-persists', [TicketController::class, 'reportProblemPersists'])->name('tickets.report-problem-persists');
    Route::patch('/tickets/{ticket}/restore', [TicketController::class, 'restore'])->name('tickets.restore');
    Route::patch('/tickets/{ticket}/status', [TicketController::class, 'updateStatus'])->name('tickets.status.update');
    Route::patch('/tickets/{ticket}/visibility', [TicketController::class, 'updateVisibility'])->name('tickets.visibility.update');
    Route::delete('/ticket-attachments/{attachment}', [TicketAttachmentController::class, 'destroy'])->name('ticket-attachments.destroy');
    Route::delete('/tickets/{ticket}/watchers', [TicketWatcherController::class, 'destroy'])->name('tickets.watchers.destroy');
});
