<?php

use App\Http\Controllers\Admin\GroupController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CourseController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', CalendarController::class)->name('dashboard');

    Route::resource('courses', CourseController::class)->except(['index', 'show']);

    Route::middleware('can:manage-groups')->prefix('admin/groups')->name('admin.groups')->group(function () {
        Route::get('/', [GroupController::class, 'index']);
        Route::post('/', [GroupController::class, 'store'])->name('.store');
        Route::get('{group}/edit', [GroupController::class, 'edit'])->name('.edit');
        Route::put('{group}', [GroupController::class, 'update'])->name('.update');
        Route::delete('{group}', [GroupController::class, 'destroy'])->name('.destroy');
    });

    Route::middleware('can:manage-rooms')->prefix('admin/rooms')->name('admin.rooms')->group(function () {
        Route::get('/', [RoomController::class, 'index']);
        Route::post('close', [RoomController::class, 'store'])->name('.close');
        Route::post('{room}/reopen', [RoomController::class, 'destroy'])->name('.reopen');
    });
});

require __DIR__.'/settings.php';
