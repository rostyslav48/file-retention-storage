<?php

use App\Http\Controllers\DeleteFileController;
use App\Http\Controllers\FileListController;
use App\Http\Controllers\FilePreviewController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

Route::get('/', [UploadController::class, 'create'])->name('upload');
Route::post('/files', [UploadController::class, 'store'])->name('files.store');

Route::get('/files', [FileListController::class, 'index'])->name('files.index');
Route::get('/files/{uuid}/download', [FileListController::class, 'download'])
    ->whereUuid('uuid')
    ->name('files.download');
Route::get('/files/{uuid}/content', FilePreviewController::class)
    ->whereUuid('uuid')
    ->name('files.content');

Route::delete('/files/{uuid}', DeleteFileController::class)
    ->whereUuid('uuid')
    ->name('files.destroy');
