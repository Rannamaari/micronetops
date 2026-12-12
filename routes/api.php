<?php

use App\Http\Controllers\Api\BusinessExpenseController;
use App\Http\Controllers\Api\JobController as ApiJobController;
use App\Http\Controllers\Api\JobDeskController as ApiJobDeskController;
use App\Http\Controllers\Api\BotHelperController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\FaultTicketController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\HrAttendanceController;
use App\Http\Controllers\Api\HrEmployeeController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Api\SalesController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| OpenClaw Bot API Routes
|--------------------------------------------------------------------------
| Protected by a static bearer token (OPENCLAW_API_TOKEN in .env).
| All routes here are stateless (no session / CSRF).
*/

Route::middleware('api.token')->group(function () {

    // --- Bot Helper (cached lookups) ---
    Route::get('/bot/bootstrap', [BotHelperController::class, 'bootstrap']);

    // --- Dashboard ---
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // --- Inventory ---
    Route::prefix('inventory')->group(function () {
        Route::get('/',          [InventoryController::class, 'index']);
        Route::post('/',         [InventoryController::class, 'store']);
        Route::get('/search',    [InventoryController::class, 'search']);
        Route::post('/update',   [InventoryController::class, 'update']);
        Route::delete('/{id}',   [InventoryController::class, 'destroy']);
    });

    // --- Customers ---
    Route::prefix('customers')->group(function () {
        Route::get('/search',    [CustomerController::class, 'search']);
        Route::post('/',         [CustomerController::class, 'store']);
        Route::get('/{id}',      [CustomerController::class, 'show']);
        Route::patch('/{id}',    [CustomerController::class, 'update']);
        Route::delete('/{id}',   [CustomerController::class, 'destroy']);
    });

    // --- Sales (Micro Moto / Micro Cool) ---
    Route::prefix('sales')->group(function () {
        Route::get('/',           [SalesController::class, 'index']);
        Route::post('/',          [SalesController::class, 'store']);
        Route::get('/today',      [SalesController::class, 'today']);
        Route::delete('/{id}',    [SalesController::class, 'destroy']);
    });

    // --- Jobs (create jobs + quotation/invoice for bot) ---
    Route::prefix('jobs')->group(function () {
        Route::post('/',                [ApiJobController::class, 'store']);
        Route::get('/{id}',             [ApiJobController::class, 'show']);
        Route::post('/{id}/convert-invoice', [ApiJobController::class, 'convertInvoice']);
        Route::patch('/{id}/status',    [ApiJobController::class, 'updateStatus']);
        Route::post('/{id}/payments',   [ApiJobController::class, 'addPayment']);
        Route::post('/{id}/items',      [ApiJobController::class, 'addItem']);
        Route::delete('/{id}/items/{itemId}', [ApiJobController::class, 'removeItem']);
        Route::get('/{id}/quotation',   [ApiJobController::class, 'quotationHtml']);
        Route::get('/{id}/invoice',     [ApiJobController::class, 'invoiceHtml']);

        // Job Desk
        Route::post('/{id}/notes',      [ApiJobDeskController::class, 'addNote']);
        Route::post('/{id}/contact',    [ApiJobDeskController::class, 'contact']);
        Route::patch('/{id}/assignees', [ApiJobDeskController::class, 'assignees']);
        Route::post('/{id}/cancel',     [ApiJobDeskController::class, 'cancel']);
    });

    // --- Job Desk (staff list + everything that needs attention) ---
    Route::prefix('desk')->group(function () {
        Route::get('/staff',  [ApiJobDeskController::class, 'staff']);
        Route::get('/alerts', [ApiJobDeskController::class, 'alerts']);
    });

    // --- Fault Tickets ---
    Route::prefix('faults')->group(function () {
        Route::get('/',             [FaultTicketController::class, 'index']);
        Route::post('/',            [FaultTicketController::class, 'store']);
        Route::get('/{id}',         [FaultTicketController::class, 'show']);
        Route::patch('/{id}/assign',[FaultTicketController::class, 'assign']);
        Route::patch('/{id}/resolve',[FaultTicketController::class, 'resolve']);
        Route::patch('/{id}/close', [FaultTicketController::class, 'close']);
    });

    // --- Leads ---
    Route::prefix('leads')->group(function () {
        Route::post('/',         [LeadController::class, 'store']);
        Route::get('/pending',   [LeadController::class, 'pending']);
    });

    // --- Business Expenses (COGS + Operating) ---
    Route::prefix('expenses')->group(function () {
        Route::get('/',             [BusinessExpenseController::class, 'index']);
        Route::post('/',            [BusinessExpenseController::class, 'store']);
        Route::delete('/{id}',      [BusinessExpenseController::class, 'destroy']);
        Route::get('/categories',   [BusinessExpenseController::class, 'categories']);
        Route::get('/business-units',[BusinessExpenseController::class, 'businessUnits']);
        Route::get('/vendors',      [BusinessExpenseController::class, 'vendors']);
        Route::post('/vendors',     [BusinessExpenseController::class, 'createVendor']);
        Route::get('/accounts',     [BusinessExpenseController::class, 'accounts']);
    });

    // --- HR (Employees + Attendance) ---
    Route::prefix('hr')->group(function () {
        // Employees
        Route::get('/employees',        [HrEmployeeController::class, 'index']);
        Route::post('/employees',       [HrEmployeeController::class, 'store']);
        Route::get('/employees/{id}',   [HrEmployeeController::class, 'show']);
        Route::patch('/employees/{id}', [HrEmployeeController::class, 'update']);
        Route::delete('/employees/{id}',[HrEmployeeController::class, 'destroy']);

        // Attendance
        Route::get('/attendance',       [HrAttendanceController::class, 'index']); // by date or month
        Route::post('/attendance',      [HrAttendanceController::class, 'mark']);  // mark single day
        Route::post('/attendance/mark-all-present', [HrAttendanceController::class, 'markAllPresent']); // bulk
    });

    // --- Petty Cash ---
    Route::prefix('petty-cash')->group(function () {
        Route::post('/',       [ExpenseController::class, 'store']);
        Route::get('/pending', [ExpenseController::class, 'pending']);
    });
});

/*
|--------------------------------------------------------------------------
| Read-only finance snapshot
|--------------------------------------------------------------------------
| GET only. Accepts FINANCE_READ_TOKEN (php artisan finance:token), which
| works on this route and nowhere else, or the main bot token.
*/
Route::middleware('api.read')->get('/finance/snapshot', [FinanceController::class, 'snapshot']);
