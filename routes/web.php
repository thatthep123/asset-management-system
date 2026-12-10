<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BorrowRecordController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes (ทุกคนเข้าถึงได้โดยไม่ต้องล็อกอิน)
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    session()->keep(['success', 'error']);

    return redirect()->route('assets.index');
});
Route::middleware([
    'cache.headers:no_store;no_cache;must_revalidate;max_age=0',
])->group(static function (): void {
    /*
    |--------------------------------------------------------------------------
    | Authentication Routes (Guest Only)
    |--------------------------------------------------------------------------
    */
    Route::controller(RegisteredUserController::class)
        ->prefix('/auth')
        ->middleware('guest')
        ->group(static function (): void {
            Route::get('/register', 'showRegistrationForm')->name('register');
            Route::post('/register', 'register')->name('auth.register.store');
        });

    Route::controller(AuthenticatedSessionController::class)
        ->prefix('/auth')
        ->middleware('guest')
        ->group(static function (): void {
            Route::get('/login', 'showLoginForm')->name('login');
            Route::post('/login', 'authenticate')->name('auth.login');
        });
    Route::post('/auth/logout', [AuthenticatedSessionController::class, 'logout'])
        ->middleware('auth')
        ->name('auth.logout');
    Route::post('/logout', [AuthenticatedSessionController::class, 'logout'])->name('logout');

    Route::controller(AssetController::class)
        ->prefix('/assets')
        ->name('assets.')
        ->group(static function (): void {
            Route::get('', 'list')->name('index');
            Route::get('/{asset}', [AssetController::class, 'view'])->name('show');
            Route::get('/{asset}/qr', 'printQr')->name('qr');
        });

    /*
    |--------------------------------------------------------------------------
    | Protected Routes (ต้อง Login ผ่าน auth middleware - การตรวจสิทธิ์ระดับบทบาทอิงตาม Policy/Gate)
    |--------------------------------------------------------------------------
    */
    Route::middleware('auth')
        ->group(static function (): void {
            // 1. ฟังก์ชันจัดการรหัสผ่าน
            Route::post('password', [PasswordController::class, 'update'])->name('password.update');

            // 2. ฟังก์ชันทั่วไปของผู้ใช้ (Profile & Dashboard Redirect)
            Route::get('/dashboard', function () {
                session()->keep(['success', 'error']);

                if (request()->user()->isAdmin()) {
                    return redirect()->route('admin.dashboard');
                }

                return redirect()->route('assets.index');
            })->name('dashboard');

            Route::controller(ProfileController::class)
                ->prefix('/profile')
                ->name('profile.')
                ->group(static function (): void {
                    Route::get('', 'showUpdateForm')->name('edit');
                    Route::post('', 'update')->name('update');
                });

            // 3. ฟังก์ชันการยืมของพนักงาน (User Borrow Actions)
            Route::controller(BorrowRecordController::class)
                ->prefix('/borrows')
                ->name('borrows.')
                ->group(static function (): void {
                    Route::get('/assets/{asset}/borrow', 'showCreateForm')->name('create');
                    Route::post('/assets/{asset}/borrow', 'create')->name('store');
                    Route::get('/my-borrows', 'myList')->name('my');
                    Route::post('/my-borrows/{borrowRecord}/cancel', 'delete')->name('cancel');
                });

            // 4. ผู้ดูแลระบบ: แดชบอร์ด
            Route::controller(DashboardController::class)
                ->prefix('/admin')
                ->name('admin.')
                ->group(static function (): void {
                    Route::get('/dashboard', 'index')->name('dashboard');
                });

            // 5. ผู้ดูแลระบบ: จัดการหมวดหมู่ (Category CRUD - ตรวจสิทธิ์ผ่าน CategoryPolicy)
            Route::controller(CategoryController::class)
                ->prefix('categories')
                ->name('categories.')
                ->group(static function (): void {
                    Route::get('', 'list')->name('index');
                    Route::get('/create', 'showCreateForm')->name('create');
                    Route::post('', 'create')->name('store');
                    Route::get('/{category}/edit', 'showUpdateForm')->name('edit');
                    Route::post('/{category}', 'update')->name('update');
                    Route::post('/{category}/delete', 'delete')->name('destroy');
                });

            // 6. ผู้ดูแลระบบ: จัดการครุภัณฑ์ (Asset Management - ตรวจสิทธิ์ผ่าน AssetPolicy)
            Route::controller(AssetController::class)
                ->prefix('admin/assets')
                ->name('assets.')
                ->group(static function (): void {
                    Route::get('/create', 'showCreateForm')->name('create');
                    Route::post('', 'create')->name('store');
                    Route::get('/{asset}/edit', 'showUpdateForm')->name('edit');
                    Route::post('/{asset}', 'update')->name('update');
                    Route::post('/{asset}/delete', 'delete')->name('destroy');
                });

            // 7. ผู้ดูแลระบบ: อนุมัติและจัดการรายการยืม-คืน (Borrow Management - ตรวจสิทธิ์ผ่าน BorrowRecordPolicy)
            Route::controller(BorrowRecordController::class)
                ->prefix('admin/borrows')
                ->name('admin.borrows.')
                ->group(static function (): void {
                    Route::get('', 'list')->name('index');
                    Route::post('/{borrowRecord}/approve', 'approve')->name('approve');
                    Route::post('/{borrowRecord}/reject', 'reject')->name('reject');
                    Route::post('/{borrowRecord}/return', 'returnAsset')->name('return');
                });

            // 8. ผู้ดูแลระบบ: จัดการผู้ใช้งาน (User Management - ตรวจสิทธิ์ผ่าน UserPolicy)
            Route::controller(UserController::class)
                ->prefix('admin/users')
                ->name('admin.users.')
                ->group(static function (): void {
                    Route::get('', 'list')->name('index');
                    Route::get('/create', 'showCreateForm')->name('create');
                    Route::post('', 'create')->name('store');
                    Route::get('/{user}', [UserController::class, 'view'])->name('show');
                    Route::get('/{user}/edit', 'showUpdateForm')->name('edit');
                    Route::post('/{user}', 'update')->name('update');
                    Route::post('/{user}/active', 'setActive')->name('active');
                });
        });
});
