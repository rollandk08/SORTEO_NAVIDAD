<?php

use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\ChristmasTreeController;
use App\Http\Controllers\DrawController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\SecretController;
use App\Http\Middleware\RequireSecretReveal;
use Illuminate\Support\Facades\Route;

Route::get('/', [InvitationController::class, 'create'])->name('home');
Route::get('/admin/login', [AdminSessionController::class, 'create'])->name('login');
Route::post('/admin/login', [AdminSessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
Route::post('/admin/logout', [AdminSessionController::class, 'destroy'])->middleware('auth:web')->name('logout');
Route::get('/join', [InvitationController::class, 'create'])->name('join');
Route::post('/join', [InvitationController::class, 'accept'])->middleware('throttle:invitations')->name('join.accept');
Route::get('/join/name', [InvitationController::class, 'showName'])->name('join.name');
Route::post('/join/name', [InvitationController::class, 'storeName'])->middleware('throttle:invitation-name')->name('join.name.store');
Route::post('/leave', [InvitationController::class, 'destroy'])->name('leave');

Route::prefix('admin')->name('admin.')->middleware('auth:web')->scopeBindings()->group(function () {
    Route::get('/events', [EventController::class, 'index'])->name('events.index');
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
    Route::patch('/events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::post('/events/{event}/open', [EventController::class, 'open'])->name('events.open');
    Route::post('/events/{event}/close', [EventController::class, 'close'])->name('events.close');
    Route::post('/events/{event}/draw', [DrawController::class, 'store'])->middleware('throttle:6,1')->name('events.draw');
    Route::post('/events/{event}/rounds', [DrawController::class, 'newRound'])->middleware('throttle:6,1')->name('events.rounds');
    Route::post('/events/{event}/participants', [ParticipantController::class, 'store'])->name('participants.store');
    Route::patch('/events/{event}/participants/{participant}', [ParticipantController::class, 'update'])->name('participants.update');
    Route::delete('/events/{event}/participants/{participant}', [ParticipantController::class, 'destroy'])->name('participants.destroy');
    Route::post('/events/{event}/invitations/initial', [InvitationController::class, 'issueInitial'])->name('invitations.initial');
    Route::post('/events/{event}/participants/{participant}/invitation', [InvitationController::class, 'issue'])->name('invitations.issue');
});

Route::middleware('invitation.active')->group(function () {
    Route::get('/my-secret', [SecretController::class, 'show'])->name('secret.show');
    Route::post('/my-secret/reveal', [SecretController::class, 'reveal'])->middleware('throttle:10,1')->name('secret.reveal');
    Route::middleware(RequireSecretReveal::class)->group(function () {
        Route::get('/christmas-tree', [ChristmasTreeController::class, 'show'])->name('tree.show');
        Route::put('/christmas-tree/wishlist', [ChristmasTreeController::class, 'update'])->name('tree.wishlist');
        Route::put('/christmas-tree/hook', [ChristmasTreeController::class, 'move'])->name('tree.hook');
        Route::post('/christmas-tree/seen', [ChristmasTreeController::class, 'seen'])->name('tree.seen');
    });
    Route::redirect('/my-wishlist', '/christmas-tree')->name('wishlist.show');
});
