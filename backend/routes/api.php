<?php

use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Identity\SessionController;
use App\Http\Middleware\AssignApiTrace;
use App\Http\Middleware\EnsureAccountEnabled;
use Illuminate\Support\Facades\Route;

Route::get('/user', [SessionController::class, 'getCurrentUser'])
    ->middleware([AssignApiTrace::class, 'auth:sanctum', EnsureAccountEnabled::class])->name('session.getCurrentUser');
Route::middleware([AssignApiTrace::class, 'auth:sanctum', EnsureAccountEnabled::class, 'throttle:companies'])->group(function (): void {
    Route::post('/company-logos', [CompanyController::class, 'uploadCompanyLogo'])->name('companies.uploadCompanyLogo');
    Route::post('/companies', [CompanyController::class, 'registerCompany'])->name('companies.registerCompany');
    Route::get('/companies', [CompanyController::class, 'searchCompanies'])->name('companies.searchCompanies');
    Route::get('/companies/{companyId}/logo', [CompanyController::class, 'getCompanyLogo'])->whereUuid('companyId')->name('companies.getCompanyLogo');
    Route::get('/companies/{companyId}', [CompanyController::class, 'getCompany'])->whereUuid('companyId')->name('companies.getCompany');
});
