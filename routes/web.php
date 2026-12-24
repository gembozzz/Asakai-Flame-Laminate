<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardRealtimeController;
use App\Http\Controllers\DowntimeController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\FoamReceivingController;
use App\Http\Controllers\FabricReceivingController;
use App\Http\Controllers\InternalRejectController;
use App\Http\Controllers\JoinFoamController;
use App\Http\Controllers\JoinWipController;
use App\Http\Controllers\JoinFabricController;
use App\Http\Controllers\ProductionScanReportController;
use App\Http\Controllers\MaketoryController;
use App\Http\Controllers\ItemMasterController;
use App\Http\Controllers\OutflowDefectController;
use App\Http\Controllers\PPEController;
use App\Http\Controllers\ProdAchievController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SchProdController;
use App\Http\Controllers\ScheduleModeSettingController;
use App\Http\Controllers\SchJoinWipController;
use App\Http\Controllers\SchWipController;
use App\Http\Controllers\ScrimReceivingController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VersionController;
use App\Http\Controllers\WarehouseFoamController;
use App\Http\Controllers\WarehouseFoamSummaryController;
use App\Http\Controllers\WarehouseFabricController;
use App\Http\Controllers\WarehouseFabricSummaryController;
use App\Http\Controllers\WarehouseScrimController;
use App\Http\Controllers\WarehouseScrimSummaryController;
use App\Http\Controllers\WarehouseWipController;
use App\Http\Controllers\WarehouseWipSummaryController;
use App\Http\Controllers\WarehouseFinishGoodController;
use App\Http\Controllers\WarehouseFinishGoodSummaryController;
use App\Http\Controllers\WorkAccidentController;
use App\Http\Controllers\CalibrationController;
use App\Http\Controllers\CalibrationExportController;
use App\Http\Controllers\CalibrationReminderController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/', function () {
        return redirect()->route('dashboard.production.realtime');
    })->name('home');
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permission:dashboard.view')->name('dashboard');
    Route::view('/kiosk', 'kiosk')
        ->middleware('permission:dashboard.view')
        ->name('kiosk');
    Route::get('/dashboard/production', [DashboardRealtimeController::class, 'production'])
        ->middleware('permission:dashboard.production.view')
        ->name('dashboard.production.realtime');
    Route::get('/dashboard/production/data', [DashboardRealtimeController::class, 'productionData'])
        ->middleware('permission:dashboard.production.view')
        ->name('dashboard.production.realtime.data');
    Route::get('/production/realtime/data', [DashboardRealtimeController::class, 'productionData'])
        ->middleware('permission:dashboard.production.view')
        ->name('production.realtime.data');
    Route::get('/dashboard/production/realtime/downtime', [DashboardController::class, 'productionDowntime'])
        ->middleware('permission:dashboard.production.view')
        ->name('dashboard.production.realtime.downtime');
    Route::get('/dashboard/chart/{chart}', [DashboardController::class, 'chart'])
        ->whereIn('chart', ['prod', 'flow', 'quality', 'acc', 'acc_summary'])
        ->name('dashboard.chart');
    Route::get('/dashboard/production/achievement', [DashboardController::class, 'productionAchievement'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard.production.achievement');
    Route::get('/dashboard/production/today', [DashboardController::class, 'productionToday'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard.production.today');
    Route::get('/dashboard/production/downtime', [DashboardController::class, 'productionDowntime'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard.production.downtime');
    Route::get('/dashboard/production/monthly', [DashboardController::class, 'productionMonthly'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard.production.monthly');
    Route::get('/dashboard/quality-calendar', [DashboardController::class, 'qualityCalendar'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard.quality-calendar');
    Route::get('/dashboard/quality/pareto', [DashboardController::class, 'qualityPareto'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard.quality.pareto');
    Route::get('/dashboard/quality/trend', [DashboardController::class, 'qualityTrend'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard.quality.trend');
    Route::get('/dashboard/quality/trend/types', [DashboardController::class, 'qualityTrendTypes'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard.quality.trend.types');
    Route::get('/dashboard/absent', [DashboardController::class, 'absent'])
        ->name('dashboard.absent');
    Route::get('/dashboard/photos', [DashboardController::class, 'photos'])->name('dashboard.photos');
    Route::get('/dashboard/safety', [DashboardController::class, 'safety'])->name('dashboard.safety');
    Route::get('/dashboard/safety/accidents', [DashboardController::class, 'safetyAccidents'])
        ->name('dashboard.safety.accidents');

    Route::get('/export/quality-internal', [ReportExportController::class, 'qualityInternal'])
        ->middleware('permission:internal-reject.view')
        ->name('export.quality-internal');
    Route::get('/export/quality-internal/pdf', [ReportExportController::class, 'qualityInternalPdf'])
        ->middleware('permission:internal-reject.view')
        ->name('export.quality-internal.pdf');
    Route::get('/export/quality-external', [ReportExportController::class, 'qualityExternal'])
        ->middleware('permission:outflow-defect.view')
        ->name('export.quality-external');
    Route::get('/export/quality-external/pdf', [ReportExportController::class, 'qualityExternalPdf'])
        ->middleware('permission:outflow-defect.view')
        ->name('export.quality-external.pdf');
    Route::get('/export/production-achievement', [ReportExportController::class, 'productionAchievement'])
        ->middleware('permission:prod-achiev.view')
        ->name('export.production-achievement');
    Route::get('/export/production-achievement/pdf', [ReportExportController::class, 'productionAchievementPdf'])
        ->middleware('permission:prod-achiev.view')
        ->name('export.production-achievement.pdf');
    Route::get('/export/downtime', [ReportExportController::class, 'downtime'])
        ->middleware('permission:downtime.view')
        ->name('export.downtime');
    Route::get('/export/downtime/pdf', [ReportExportController::class, 'downtimePdf'])
        ->middleware('permission:downtime.view')
        ->name('export.downtime.pdf');
    Route::get('/export/attendance', [ReportExportController::class, 'attendance'])
        ->middleware('permission:attendance.view')
        ->name('export.attendance');
    Route::get('/export/attendance/pdf', [ReportExportController::class, 'attendancePdf'])
        ->middleware('permission:attendance.view')
        ->name('export.attendance.pdf');

    // user
    Route::get('/user', [UserController::class, 'index'])->middleware('permission:user.view')->name('user');
    Route::get('/user/create', [UserController::class, 'create'])->middleware('permission:user.create')->name('user.create');
    Route::post('/user', [UserController::class, 'store'])->middleware('permission:user.create')->name('user.store');
    Route::get('/user/{user}/edit', [UserController::class, 'edit'])->middleware('permission:user.edit')->name('user.edit');
    Route::put('/user/{user}', [UserController::class, 'update'])->middleware('permission:user.edit')->name('user.update');
    Route::delete('/user/{user}', [UserController::class, 'destroy'])->middleware('permission:user.delete')->name('user.destroy');

    // employee
    Route::get('/employee', [EmployeeController::class, 'index'])->middleware('permission:employee.view')->name('employee');
    Route::get('/employee/create', [EmployeeController::class, 'create'])->middleware('permission:employee.create')->name('employee.create');
    Route::post('/employee', [EmployeeController::class, 'store'])->middleware('permission:employee.create')->name('employee.store');
    Route::get('/employee/{employee}/edit', [EmployeeController::class, 'edit'])->middleware('permission:employee.edit')->name('employee.edit');
    Route::put('/employee/{employee}', [EmployeeController::class, 'update'])->middleware('permission:employee.edit')->name('employee.update');
    Route::delete('/employee/{employee}', [EmployeeController::class, 'destroy'])->middleware('permission:employee.delete')->name('employee.destroy');

    // Item Master
    Route::get('/item-master', [ItemMasterController::class, 'index'])->middleware('permission:item-master.view')->name('item-master');
    Route::get('/item-master/data', [ItemMasterController::class, 'data'])->middleware('permission:item-master.view')->name('item-master.data');
    Route::get('/item-master/filter-options', [ItemMasterController::class, 'filterOptions'])->middleware('permission:item-master.view')->name('item-master.filter-options');
    Route::get('/item-master/template', [ItemMasterController::class, 'downloadTemplate'])->middleware('permission:item-master.create')->name('item-master.template');
    Route::get('/item-master/create', [ItemMasterController::class, 'create'])->middleware('permission:item-master.create')->name('item-master.create');
    Route::post('/item-master', [ItemMasterController::class, 'store'])->middleware('permission:item-master.create')->name('item-master.store');
    Route::get('/item-master/{itemMaster}/edit', [ItemMasterController::class, 'edit'])->middleware('permission:item-master.edit')->name('item-master.edit');
    Route::put('/item-master/{itemMaster}', [ItemMasterController::class, 'update'])->middleware('permission:item-master.edit')->name('item-master.update');
    Route::delete('/item-master/{itemMaster}', [ItemMasterController::class, 'destroy'])->middleware('permission:item-master.delete')->name('item-master.destroy');
    Route::post('/item-master/import', [ItemMasterController::class, 'import'])->middleware('permission:item-master.create')->name('item-master.import');

    // attendance
    Route::get('/attendance', [AttendanceController::class, 'index'])->middleware('permission:attendance.view')->name('attendance');
    Route::get('/attendance/create', [AttendanceController::class, 'create'])->middleware('permission:attendance.create')->name('attendance.create');
    Route::post('/attendance', [AttendanceController::class, 'store'])->middleware('permission:attendance.create')->name('attendance.store');
    Route::get('/attendance/{attendance}/edit', [AttendanceController::class, 'edit'])->middleware('permission:attendance.edit')->name('attendance.edit');
    Route::put('/attendance/{attendance}', [AttendanceController::class, 'update'])->middleware('permission:attendance.edit')->name('attendance.update');
    Route::delete('/attendance/{attendance}', [AttendanceController::class, 'destroy'])->middleware('permission:attendance.delete')->name('attendance.destroy');

    // work accident
    Route::get('/work-accident', [WorkAccidentController::class, 'index'])->middleware('permission:work-accident.view')->name('work-accident');
    Route::get('/work-accident/create', [WorkAccidentController::class, 'create'])->middleware('permission:work-accident.create')->name('work-accident.create');
    Route::post('/work-accident', [WorkAccidentController::class, 'store'])->middleware('permission:work-accident.create')->name('work-accident.store');
    Route::get('/work-accident/{workAccident}/edit', [WorkAccidentController::class, 'edit'])->middleware('permission:work-accident.edit')->name('work-accident.edit');
    Route::put('/work-accident/{workAccident}', [WorkAccidentController::class, 'update'])->middleware('permission:work-accident.edit')->name('work-accident.update');
    Route::delete('/work-accident/{workAccident}', [WorkAccidentController::class, 'destroy'])->middleware('permission:work-accident.delete')->name('work-accident.destroy');

    // ppe
    Route::get('/ppe', [PPEController::class, 'index'])->middleware('permission:ppe.view')->name('ppe');
    Route::get('/ppe/create', [PPEController::class, 'create'])->middleware('permission:ppe.create')->name('ppe.create');
    Route::post('/ppe', [PPEController::class, 'store'])->middleware('permission:ppe.create')->name('ppe.store');
    Route::get('/ppe/{ppe}/edit', [PPEController::class, 'edit'])->middleware('permission:ppe.edit')->name('ppe.edit');
    Route::put('/ppe/{ppe}', [PPEController::class, 'update'])->middleware('permission:ppe.edit')->name('ppe.update');
    Route::delete('/ppe/{ppe}', [PPEController::class, 'destroy'])->middleware('permission:ppe.delete')->name('ppe.destroy');

    Route::get('/prod-achiev', [ProdAchievController::class, 'index'])->middleware('permission:prod-achiev.view')->name('prod-achiev');
    Route::get('/prod-achiev/create', [ProdAchievController::class, 'create'])->middleware('permission:prod-achiev.create')->name('prod-achiev.create');
    Route::post('/prod-achiev', [ProdAchievController::class, 'store'])->middleware('permission:prod-achiev.create')->name('prod-achiev.store');
    Route::get('/prod-achiev/{prodAchiev}/edit', [ProdAchievController::class, 'edit'])->middleware('permission:prod-achiev.edit')->name('prod-achiev.edit');
    Route::put('/prod-achiev/{prodAchiev}', [ProdAchievController::class, 'update'])->middleware('permission:prod-achiev.edit')->name('prod-achiev.update');
    Route::delete('/prod-achiev/{prodAchiev}', [ProdAchievController::class, 'destroy'])->middleware('permission:prod-achiev.delete')->name('prod-achiev.destroy');

    Route::get('/downtime', [DowntimeController::class, 'index'])->middleware('permission:downtime.view')->name('downtime');
    Route::get('/downtime/data', [DowntimeController::class, 'data'])->middleware('permission:downtime.view')->name('downtime.data');
    Route::post('/downtime', [DowntimeController::class, 'store'])->middleware('permission:downtime.create')->name('downtime.store');
    Route::get('/downtime/{id}', [DowntimeController::class, 'show'])->middleware('permission:downtime.view')->whereNumber('id')->name('downtime.show');
    Route::put('/downtime/{id}', [DowntimeController::class, 'update'])->middleware('permission:downtime.edit')->whereNumber('id')->name('downtime.update');
    Route::delete('/downtime/{id}', [DowntimeController::class, 'destroy'])->middleware('permission:downtime.delete')->whereNumber('id')->name('downtime.destroy');

    // outflow
    Route::get('/outflow-defect', [OutflowDefectController::class, 'index'])->middleware('permission:outflow-defect.view')->name('outflow-defect');
    Route::get('/outflow-defect/create', [OutflowDefectController::class, 'create'])->middleware('permission:outflow-defect.create')->name('outflow-defect.create');
    Route::post('/outflow-defect', [OutflowDefectController::class, 'store'])->middleware('permission:outflow-defect.create')->name('outflow-defect.store');
    Route::get('/outflow-defect/{outflowDefect}/edit', [OutflowDefectController::class, 'edit'])->middleware('permission:outflow-defect.edit')->name('outflow-defect.edit');
    Route::put('/outflow-defect/{outflowDefect}', [OutflowDefectController::class, 'update'])->middleware('permission:outflow-defect.edit')->name('outflow-defect.update');
    Route::delete('/outflow-defect/{outflowDefect}', [OutflowDefectController::class, 'destroy'])->middleware('permission:outflow-defect.delete')->name('outflow-defect.destroy');

    // reject internal
    Route::get('/internal-reject', [InternalRejectController::class, 'index'])->middleware('permission:internal-reject.view')->name('internal-reject');
    Route::get('/internal-reject/data', [InternalRejectController::class, 'data'])->middleware('permission:internal-reject.view')->name('internal-reject.data');
    Route::get('/internal-reject/filter-options', [InternalRejectController::class, 'filterOptions'])->middleware('permission:internal-reject.view')->name('internal-reject.filter-options');
    Route::get('/internal-reject/create', [InternalRejectController::class, 'create'])->middleware('permission:internal-reject.create')->name('internal-reject.create');
    Route::post('/internal-reject', [InternalRejectController::class, 'store'])->middleware('permission:internal-reject.create')->name('internal-reject.store');
    Route::get('/internal-reject/{internalReject}/edit', [InternalRejectController::class, 'edit'])->middleware('permission:internal-reject.edit')->name('internal-reject.edit');
    Route::put('/internal-reject/{internalReject}', [InternalRejectController::class, 'update'])->middleware('permission:internal-reject.edit')->name('internal-reject.update');
    Route::delete('/internal-reject/{internalReject}', [InternalRejectController::class, 'destroy'])->middleware('permission:internal-reject.delete')->name('internal-reject.destroy');

    // calibration
    Route::get('/calibration/reminders', [CalibrationReminderController::class, 'index'])
        ->middleware('permission:calibration-internal.view|calibration-external.view|calibration-master-schedule.view')
        ->name('calibration.reminders');
    Route::get('/calibration/master', [CalibrationController::class, 'master'])->middleware('permission:calibration-master.view')->name('calibration-master');
    Route::get('/calibration/master/data', [CalibrationController::class, 'masterData'])->middleware('permission:calibration-master.view')->name('calibration-master.data');
    Route::get('/calibration/master/filter-options', [CalibrationController::class, 'masterFilterOptions'])->middleware('permission:calibration-master.view')->name('calibration-master.filter-options');
    Route::post('/calibration/master/import', [CalibrationController::class, 'importInstruments'])
        ->middleware(['permission:calibration-master.create', 'permission:calibration-master.edit'])
        ->name('calibration-master.import');
    Route::post('/calibration/master', [CalibrationController::class, 'storeInstrument'])->middleware('permission:calibration-master.create')->name('calibration-master.store');
    Route::put('/calibration/master/{instrument}', [CalibrationController::class, 'updateInstrument'])->middleware('permission:calibration-master.edit')->name('calibration-master.update');
    Route::delete('/calibration/master/{instrument}', [CalibrationController::class, 'destroyInstrument'])->middleware('permission:calibration-master.delete')->name('calibration-master.destroy');
    Route::get('/calibration/internal', [CalibrationController::class, 'internal'])->middleware('permission:calibration-internal.view')->name('calibration-internal');
    Route::get('/calibration/internal/data', [CalibrationController::class, 'internalData'])->middleware('permission:calibration-internal.view')->name('calibration-internal.data');
    Route::put('/calibration/internal/{instrument}/schedule', [CalibrationController::class, 'updateInternalSchedule'])->middleware('permission:calibration-internal.setup|calibration-master.edit')->name('calibration-internal.setup');
    Route::post('/calibration/internal/{instrument}/records', [CalibrationController::class, 'storeInternalRecord'])->middleware('permission:calibration-internal.record')->name('calibration-internal.record.store');
    Route::delete('/calibration/internal/{instrument}/plans/{plan}/records', [CalibrationController::class, 'destroyInternalRecord'])->middleware('permission:calibration-internal.delete')->name('calibration-internal.record.destroy');
    Route::get('/calibration/external', [CalibrationController::class, 'external'])->middleware('permission:calibration-external.view')->name('calibration-external');
    Route::get('/calibration/external/data', [CalibrationController::class, 'externalData'])->middleware('permission:calibration-external.view')->name('calibration-external.data');
    Route::put('/calibration/external/{instrument}/schedule', [CalibrationController::class, 'updateExternalSchedule'])->middleware('permission:calibration-external.setup|calibration-master.edit')->name('calibration-external.setup');
    Route::post('/calibration/external/{instrument}/records', [CalibrationController::class, 'storeExternalRecord'])->middleware('permission:calibration-external.record')->name('calibration-external.record.store');
    Route::get('/calibration/master-schedule', [CalibrationController::class, 'masterSchedule'])->middleware('permission:calibration-master-schedule.view')->name('calibration-master-schedule');
    Route::get('/calibration/master-schedule/data', [CalibrationController::class, 'masterScheduleData'])->middleware('permission:calibration-master-schedule.view')->name('calibration-master-schedule.data');
    Route::put('/calibration/master-schedule/{instrument}/schedule', [CalibrationController::class, 'updateMasterSchedule'])->middleware('permission:calibration-master-schedule.setup|calibration-master.edit')->name('calibration-master-schedule.setup');
    Route::post('/calibration/master-schedule/{instrument}/records', [CalibrationController::class, 'storeMasterScheduleRecord'])->middleware('permission:calibration-master-schedule.record')->name('calibration-master-schedule.record.store');
    Route::get('/calibration/certificates/{record}', [CalibrationController::class, 'certificate'])
        ->middleware('permission:calibration-internal.view|calibration-external.view|calibration-master-schedule.view')
        ->name('calibration.certificate');
    Route::get('/calibration/certificates/{record}/preview', [CalibrationController::class, 'certificatePreview'])
        ->middleware('permission:calibration-internal.view|calibration-external.view|calibration-master-schedule.view')
        ->name('calibration.certificate.preview');
    Route::get('/calibration/master/export', [CalibrationExportController::class, 'master'])->middleware('permission:calibration.export')->name('calibration.master.export');
    Route::get('/calibration/master/pdf', [CalibrationExportController::class, 'masterPdf'])->middleware('permission:calibration.export')->name('calibration.master.pdf');
    Route::get('/calibration/internal/export', [CalibrationExportController::class, 'internal'])->middleware('permission:calibration.export')->name('calibration.internal.export');
    Route::get('/calibration/internal/pdf', [CalibrationExportController::class, 'internalPdf'])->middleware('permission:calibration.export')->name('calibration.internal.pdf');
    Route::get('/calibration/external/export', [CalibrationExportController::class, 'external'])->middleware('permission:calibration.export')->name('calibration.external.export');
    Route::get('/calibration/external/pdf', [CalibrationExportController::class, 'externalPdf'])->middleware('permission:calibration.export')->name('calibration.external.pdf');
    Route::get('/calibration/master-schedule/export', [CalibrationExportController::class, 'masterSchedule'])->middleware('permission:calibration.export')->name('calibration.master-schedule.export');
    Route::get('/calibration/master-schedule/pdf', [CalibrationExportController::class, 'masterSchedulePdf'])->middleware('permission:calibration.export')->name('calibration.master-schedule.pdf');

    // sch-prod
    Route::get('/sch-prod', [SchProdController::class, 'index'])->middleware('permission:sch-prod.view')->name('sch-prod');
    Route::get('/sch-prod/create', [SchProdController::class, 'create'])->middleware('permission:sch-prod.create')->name('sch-prod.create');
    Route::post('/sch-prod', [SchProdController::class, 'store'])->middleware('permission:sch-prod.create')->name('sch-prod.store');
    Route::get('/sch-prod/import-template', [SchProdController::class, 'downloadImportTemplate'])->middleware('permission:sch-prod.create|sch-prod.edit')->name('sch-prod.import-template');
    Route::post('/sch-prod/import', [SchProdController::class, 'importSchedule'])->middleware('permission:sch-prod.create|sch-prod.edit')->name('sch-prod.import');
    Route::post('/sch-prod/stock-impact-preview', [SchProdController::class, 'stockImpactPreview'])->middleware('permission:sch-prod.create|sch-prod.edit')->name('sch-prod.stock-impact-preview');
    Route::post('/sch-prod/carryover-preview', [SchProdController::class, 'carryoverPreview'])->middleware('permission:sch-prod.edit')->name('sch-prod.carryover-preview');
    Route::get('/sch-prod/export', [SchProdController::class, 'export'])->middleware('permission:sch-prod.view')->name('sch-prod.export');
    Route::get('/sch-prod/pdf', [SchProdController::class, 'exportPdf'])->middleware('permission:sch-prod.view')->name('sch-prod.pdf');
    Route::get('/sch-prod/schedule/{prodId}/export', [SchProdController::class, 'exportSchedule'])->middleware('permission:sch-prod.view')->name('sch-prod.schedule.export');
    Route::get('/sch-prod/schedule/{prodId}/pdf', [SchProdController::class, 'exportSchedulePdf'])->middleware('permission:sch-prod.view')->name('sch-prod.schedule.pdf');
    Route::get('/sch-prod/revision/{prodId}/snapshot', [SchProdController::class, 'revisionSnapshot'])->middleware('permission:sch-prod.view')->name('sch-prod.revision.snapshot');
    Route::delete('/sch-prod/schedule/{prodId}', [SchProdController::class, 'archiveSchedule'])->middleware('permission:sch-prod.delete')->name('sch-prod.schedule.archive');
    Route::post('/sch-prod/schedule/{prodId}/restore', [SchProdController::class, 'restoreSchedule'])->middleware('permission:sch-prod.delete')->name('sch-prod.schedule.restore');
    Route::delete('/sch-prod/schedule/{prodId}/permanent-delete', [SchProdController::class, 'permanentlyDeleteSchedule'])->middleware('permission:sch-prod.delete')->name('sch-prod.schedule.permanent-delete');
    Route::get('/sch-prod/item-masters', [SchProdController::class, 'itemMasterList'])->middleware('permission:sch-prod.create|sch-prod.edit')->name('sch-prod.item-masters');
    Route::get('/sch-prod/item-masters/filter-options', [SchProdController::class, 'itemMasterFilterOptions'])->middleware('permission:sch-prod.create|sch-prod.edit')->name('sch-prod.item-masters.filter-options');
    Route::get('/sch-prod/item-masters/{idBarang}', [SchProdController::class, 'itemMaster'])->middleware('permission:sch-prod.create|sch-prod.edit')->name('sch-prod.item-master');
    Route::get('/sch-prod/{schProd}/edit', [SchProdController::class, 'edit'])->middleware('permission:sch-prod.edit')->name('sch-prod.edit');
    Route::put('/sch-prod/{schProd}', [SchProdController::class, 'update'])->middleware('permission:sch-prod.edit')->name('sch-prod.update');
    Route::delete('/sch-prod/{schProd}', [SchProdController::class, 'destroy'])->middleware('permission:sch-prod.delete')->name('sch-prod.destroy');

    // sch-join-wip
    Route::get('/sch-join-wip', [SchJoinWipController::class, 'index'])->middleware('permission:sch-join-wip.view')->name('sch-join-wip.index');
    Route::get('/sch-join-wip/data', [SchJoinWipController::class, 'data'])->middleware('permission:sch-join-wip.view')->name('sch-join-wip.data');
    Route::get('/sch-join-wip/export', [SchJoinWipController::class, 'export'])->middleware('permission:sch-join-wip.export')->name('sch-join-wip.export');
    Route::get('/sch-join-wip/pdf', [SchJoinWipController::class, 'exportPdf'])->middleware('permission:sch-join-wip.export')->name('sch-join-wip.pdf');

    // sch-wip
    Route::get('/sch-wip', [SchWipController::class, 'index'])->middleware('permission:sch-wip.view')->name('sch-wip.index');
    Route::get('/sch-wip/create', [SchWipController::class, 'create'])->middleware('permission:sch-wip.create')->name('sch-wip.create');
    Route::post('/sch-wip', [SchWipController::class, 'store'])->middleware('permission:sch-wip.create')->name('sch-wip.store');
    Route::get('/sch-wip/import-template', [SchWipController::class, 'downloadImportTemplate'])->middleware('permission:sch-wip.create|sch-wip.edit')->name('sch-wip.import-template');
    Route::post('/sch-wip/import', [SchWipController::class, 'importSchedule'])->middleware('permission:sch-wip.create')->name('sch-wip.import');
    Route::post('/sch-wip/stock-preview', [SchWipController::class, 'stockPreview'])->middleware('permission:sch-wip.create|sch-wip.edit')->name('sch-wip.stock-preview');
    Route::get('/sch-wip/{header}/export', [SchWipController::class, 'export'])->middleware('permission:sch-wip.export')->where('header', '(?:wip-|PWS[1-2]-)[A-Za-z0-9-]+')->name('sch-wip.export');
    Route::get('/sch-wip/{header}/pdf', [SchWipController::class, 'exportPdf'])->middleware('permission:sch-wip.export')->where('header', '(?:wip-|PWS[1-2]-)[A-Za-z0-9-]+')->name('sch-wip.pdf');
    Route::get('/sch-wip/scrim-search', [SchWipController::class, 'scrimSearch'])->middleware('permission:sch-wip.create|sch-wip.edit')->name('sch-wip.scrim-search');
    Route::delete('/sch-wip/schedule/{header}', [SchWipController::class, 'archiveSchedule'])->middleware('permission:sch-wip.delete')->where('header', '(?:wip-|PWS[1-2]-)[A-Za-z0-9-]+')->name('sch-wip.schedule.archive');
    Route::post('/sch-wip/schedule/{header}/restore', [SchWipController::class, 'restoreSchedule'])->middleware('permission:sch-wip.delete')->where('header', '(?:wip-|PWS[1-2]-)[A-Za-z0-9-]+')->name('sch-wip.schedule.restore');
    Route::delete('/sch-wip/schedule/{header}/permanent-delete', [SchWipController::class, 'permanentlyDeleteSchedule'])->middleware('permission:sch-wip.delete')->where('header', '(?:wip-|PWS[1-2]-)[A-Za-z0-9-]+')->name('sch-wip.schedule.permanent-delete');
    Route::get('/sch-wip/schedule/{header}/edit', [SchWipController::class, 'editSchedule'])->middleware('permission:sch-wip.edit')->where('header', '(?:wip-|PWS[1-2]-)[A-Za-z0-9-]+')->name('sch-wip.schedule.edit');
    Route::put('/sch-wip/schedule/{header}', [SchWipController::class, 'updateSchedule'])->middleware('permission:sch-wip.edit')->where('header', '(?:wip-|PWS[1-2]-)[A-Za-z0-9-]+')->name('sch-wip.schedule.update');
    Route::get('/item-masters/wip-list', [SchWipController::class, 'wipList'])->middleware('permission:sch-wip.create|sch-wip.edit')->name('item-masters.wip-list');
    Route::get('/item-masters/{wipCode}', [SchWipController::class, 'itemMaster'])->middleware('permission:sch-wip.create|sch-wip.edit')->name('item-masters.show');
    Route::get('/sch-wip/{schWip}/edit', [SchWipController::class, 'edit'])->middleware('permission:sch-wip.edit')->name('sch-wip.edit');
    Route::put('/sch-wip/{schWip}', [SchWipController::class, 'update'])->middleware('permission:sch-wip.edit')->name('sch-wip.update');
    Route::delete('/sch-wip/{sch-wip}', [SchWipController::class, 'destroy'])->middleware('permission:sch-wip.delete')->name('sch-wip.destroy');

    // join-foam
    Route::get('/production/join-foam', [JoinFoamController::class, 'index'])->middleware('permission:join-foam.view|join-foam.track')->name('join-foam');
    Route::get('/reports/join-fabric', [ProductionScanReportController::class, 'index'])->defaults('process', 'join-fabric')->middleware('permission:join-fabric.view')->name('reports.join-fabric.index');
    Route::get('/reports/join-fabric/data', [ProductionScanReportController::class, 'data'])->defaults('process', 'join-fabric')->middleware('permission:join-fabric.view')->name('reports.join-fabric.data');
    Route::get('/reports/join-fabric/options', [ProductionScanReportController::class, 'options'])->defaults('process', 'join-fabric')->middleware('permission:join-fabric.view')->name('reports.join-fabric.options');
    Route::get('/reports/join-wip', [ProductionScanReportController::class, 'index'])->defaults('process', 'join-wip')->middleware('permission:join-wip.view')->name('reports.join-wip.index');
    Route::get('/reports/join-wip/data', [ProductionScanReportController::class, 'data'])->defaults('process', 'join-wip')->middleware('permission:join-wip.view')->name('reports.join-wip.data');
    Route::get('/reports/join-wip/options', [ProductionScanReportController::class, 'options'])->defaults('process', 'join-wip')->middleware('permission:join-wip.view')->name('reports.join-wip.options');
    Route::get('/reports/join-foam', [ProductionScanReportController::class, 'index'])->defaults('process', 'join-foam')->middleware('permission:join-foam.view|join-foam.track')->name('reports.join-foam.index');
    Route::get('/reports/join-foam/data', [ProductionScanReportController::class, 'data'])->defaults('process', 'join-foam')->middleware('permission:join-foam.view|join-foam.track')->name('reports.join-foam.data');
    Route::get('/reports/join-foam/options', [ProductionScanReportController::class, 'options'])->defaults('process', 'join-foam')->middleware('permission:join-foam.view|join-foam.track')->name('reports.join-foam.options');
    Route::post('/production/join-foam/schedule', [JoinFoamController::class, 'schedule'])->middleware('permission:join-foam.view')->name('join-foam.schedule');
    Route::get('/production/join-foam/tracking/schedules', [JoinFoamController::class, 'trackingSchedules'])->middleware('permission:join-foam.track')->name('join-foam.track.schedules');
    Route::get('/production/join-foam/tracking/{schedule}/export', [JoinFoamController::class, 'trackingExport'])->middleware('permission:join-foam.track')->where('schedule', 'wip-[A-Za-z0-9-]+')->name('join-foam.track.export');
    Route::get('/production/join-foam/tracking/{schedule}/pdf', [JoinFoamController::class, 'trackingPdf'])->middleware('permission:join-foam.track')->where('schedule', 'wip-[A-Za-z0-9-]+')->name('join-foam.track.pdf');
    Route::get('/production/join-foam/tracking/{schedule}', [JoinFoamController::class, 'trackingShow'])->middleware('permission:join-foam.track')->where('schedule', 'wip-[A-Za-z0-9-]+')->name('join-foam.track.show');
    Route::post('/production/join-foam/scan', [JoinFoamController::class, 'scan'])->middleware('permission:join-foam.scan')->name('join-foam.scan');
    Route::delete('/production/join-foam/scan/{scan}', [JoinFoamController::class, 'destroyScan'])->middleware('permission:join-foam.scan-delete')->name('join-foam.scan.destroy');
    Route::get('/production/join-foam/trial-usage/{id}/rolls', [JoinFoamController::class, 'trialUsageRolls'])->middleware('permission:join-foam.trial-input')->whereNumber('id')->name('join-foam.trial-usage.rolls');
    Route::get('/production/join-foam/trial-usage/{id}/scrims', [JoinFoamController::class, 'trialUsageScrims'])->middleware('permission:join-foam.trial-input')->whereNumber('id')->name('join-foam.trial-usage.scrims');
    Route::post('/production/join-foam/trial-usage/{id}', [JoinFoamController::class, 'trialUsageStore'])->middleware('permission:join-foam.trial-input')->whereNumber('id')->name('join-foam.trial-usage.store');
    Route::delete('/production/join-foam/trial-usage/{usage}', [JoinFoamController::class, 'trialUsageDestroy'])->middleware('permission:join-foam.trial-input')->whereNumber('usage')->name('join-foam.trial-usage.destroy');
    Route::redirect('/join-foam', '/production/join-foam')->middleware('permission:join-foam.view');
    // foam receiving
    Route::get('/foam-receiving', [FoamReceivingController::class, 'index'])->middleware('permission:foam-receiving.view')->name('foam-receiving.index');
    Route::get('/foam-receiving/data', [FoamReceivingController::class, 'data'])->middleware('permission:foam-receiving.view')->name('foam-receiving.data');
    Route::get('/foam-receiving/next-number', [FoamReceivingController::class, 'nextNumber'])->middleware('permission:foam-receiving.scan')->name('foam-receiving.next-number');
    Route::post('/foam-receiving/scan', [FoamReceivingController::class, 'scan'])->middleware('permission:foam-receiving.scan')->name('foam-receiving.scan');
    Route::post('/foam-receiving/batches/{batchId}/complete', [FoamReceivingController::class, 'completeBatch'])->middleware('permission:foam-receiving.scan')->whereNumber('batchId')->name('foam-receiving.batch.complete');
    Route::get('/foam-receiving/export/{date}', [FoamReceivingController::class, 'export'])->middleware('permission:foam-receiving.view')->where('date', '\d{4}-\d{2}-\d{2}')->name('foam-receiving.export');
    Route::get('/foam-receiving/export/{date}/pdf', [FoamReceivingController::class, 'exportPdf'])->middleware('permission:foam-receiving.view')->where('date', '\d{4}-\d{2}-\d{2}')->name('foam-receiving.pdf');
    Route::delete('/foam-receiving/{id}', [FoamReceivingController::class, 'destroy'])->middleware('permission:foam-receiving.delete')->whereNumber('id')->name('foam-receiving.destroy');
    Route::prefix('scrim-receiving')->name('scrim-receiving.')->group(function (): void {
        Route::get('/', [ScrimReceivingController::class, 'index'])->middleware('permission:scrim-receiving.view')->name('index');
        Route::get('/next-number', [ScrimReceivingController::class, 'nextNumber'])->middleware('permission:scrim-receiving.create')->name('next-number');
        Route::get('/item-master-search', [ScrimReceivingController::class, 'itemMasterSearch'])->middleware('permission:scrim-receiving.create|scrim-receiving.edit')->name('item-master-search');
        Route::post('/', [ScrimReceivingController::class, 'store'])->middleware('permission:scrim-receiving.create')->name('store');
        Route::post('/batches/{batchId}/complete', [ScrimReceivingController::class, 'completeBatch'])->middleware('permission:scrim-receiving.create')->whereNumber('batchId')->name('batch.complete');
        Route::put('/{id}', [ScrimReceivingController::class, 'update'])->middleware('permission:scrim-receiving.edit')->whereNumber('id')->name('update');
        Route::delete('/{id}', [ScrimReceivingController::class, 'destroy'])->middleware('permission:scrim-receiving.delete')->whereNumber('id')->name('destroy');
        Route::get('/export', [ScrimReceivingController::class, 'export'])->middleware('permission:scrim-receiving.export')->name('export');
        Route::get('/export/pdf', [ScrimReceivingController::class, 'exportPdf'])->middleware('permission:scrim-receiving.export')->name('pdf');
    });
    Route::prefix('fabric-receiving')->name('fabric-receiving.')->group(function (): void {
        Route::get('/', [FabricReceivingController::class, 'index'])->middleware('permission:fabric-receiving.view')->name('index');
        Route::get('/data', [FabricReceivingController::class, 'data'])->middleware('permission:fabric-receiving.view')->name('data');
        Route::get('/filter-options', [FabricReceivingController::class, 'filterOptions'])->middleware('permission:fabric-receiving.view')->name('filter-options');
        Route::get('/item-master-search', [FabricReceivingController::class, 'itemMasterSearch'])->middleware('permission:fabric-receiving.create|fabric-receiving.edit')->name('item-master-search');
        Route::get('/next-number', [FabricReceivingController::class, 'nextNumber'])->middleware('permission:fabric-receiving.create')->name('next-number');
        Route::get('/label-batches', [FabricReceivingController::class, 'labelBatches'])->middleware('permission:fabric-receiving.view|fabric-receiving.create|fabric-receiving.edit')->name('label-batches');
        Route::get('/label-batches/{receivingNo}/preview', [FabricReceivingController::class, 'labelBatchPreview'])->middleware('permission:fabric-receiving.view|fabric-receiving.create|fabric-receiving.edit')->where('receivingNo', '[A-Za-z0-9-]+')->name('label-batches.preview');
        Route::get('/label-batches/{receivingNo}/print', [FabricReceivingController::class, 'labelBatchPrint'])->middleware('permission:fabric-receiving.view|fabric-receiving.create|fabric-receiving.edit')->where('receivingNo', '[A-Za-z0-9-]+')->name('label-batch-print');
        Route::get('/{id}/label', [FabricReceivingController::class, 'label'])->middleware('permission:fabric-receiving.view|fabric-receiving.create|fabric-receiving.edit')->whereNumber('id')->name('label');
        Route::post('/', [FabricReceivingController::class, 'store'])->middleware('permission:fabric-receiving.create')->name('store');
        Route::put('/{id}', [FabricReceivingController::class, 'update'])->middleware('permission:fabric-receiving.edit')->whereNumber('id')->name('update');
        Route::delete('/{id}', [FabricReceivingController::class, 'destroy'])->middleware('permission:fabric-receiving.delete')->whereNumber('id')->name('destroy');
        Route::get('/export', [FabricReceivingController::class, 'export'])->middleware('permission:fabric-receiving.export')->name('export');
        Route::get('/export/pdf', [FabricReceivingController::class, 'exportPdf'])->middleware('permission:fabric-receiving.export')->name('pdf');
    });
    Route::prefix('warehouse-fabric')->name('warehouse-fabric.')->group(function (): void {
        Route::get('/', [WarehouseFabricController::class, 'index'])->middleware('permission:warehouse-fabric.view')->name('index');
        Route::get('/data', [WarehouseFabricController::class, 'data'])->middleware('permission:warehouse-fabric.view')->name('data');
        Route::get('/{id}/movements', [WarehouseFabricController::class, 'movements'])->middleware('permission:warehouse-fabric.view')->whereNumber('id')->name('movements');
        Route::put('/{id}/location', [WarehouseFabricController::class, 'updateLocation'])->middleware('permission:warehouse-fabric.update')->whereNumber('id')->name('update-location');
        Route::put('/{id}/complete-auto', [WarehouseFabricController::class, 'completeAuto'])->middleware('permission:warehouse-fabric.update')->whereNumber('id')->name('complete-auto');
        Route::get('/export', [WarehouseFabricController::class, 'export'])->middleware('permission:warehouse-fabric.export')->name('export');
        Route::get('/export/pdf', [WarehouseFabricController::class, 'exportPdf'])->middleware('permission:warehouse-fabric.export')->name('pdf');
    });
    Route::prefix('warehouse-fabric/summary')->name('warehouse-fabric.summary.')->group(function (): void {
        Route::get('/', [WarehouseFabricSummaryController::class, 'index'])->middleware('permission:warehouse-fabric-summary.view')->name('index');
        Route::get('/data', [WarehouseFabricSummaryController::class, 'data'])->middleware('permission:warehouse-fabric-summary.view')->name('data');
        Route::get('/detail', [WarehouseFabricSummaryController::class, 'detail'])->middleware('permission:warehouse-fabric-summary.view')->name('detail');
        Route::get('/correction-options', [WarehouseFabricSummaryController::class, 'correctionOptions'])->name('correction-options');
        Route::post('/correct', [WarehouseFabricSummaryController::class, 'correct'])->name('correct');
        Route::post('/threshold', [WarehouseFabricSummaryController::class, 'updateThreshold'])->name('threshold');
        Route::get('/export', [WarehouseFabricSummaryController::class, 'export'])->middleware('permission:warehouse-fabric-summary.export')->name('export');
        Route::get('/export/pdf', [WarehouseFabricSummaryController::class, 'exportPdf'])->middleware('permission:warehouse-fabric-summary.export')->name('pdf');
    });
    Route::prefix('warehouse-foam')->name('warehouse-foam.')->group(function (): void {
        Route::get('/', [WarehouseFoamController::class, 'index'])->middleware('permission:warehouse-foam.view')->name('index');
        Route::get('/data', [WarehouseFoamController::class, 'data'])->middleware('permission:warehouse-foam.view')->name('data');
        Route::get('/{id}/movements', [WarehouseFoamController::class, 'movements'])->middleware('permission:warehouse-foam.view')->whereNumber('id')->name('movements');
        Route::put('/{id}/location', [WarehouseFoamController::class, 'updateLocation'])->middleware('permission:warehouse-foam.update')->whereNumber('id')->name('update-location');
        Route::post('/{id}/adjust', [WarehouseFoamController::class, 'adjust'])->middleware('permission:warehouse-foam.update')->whereNumber('id')->name('adjust');
        Route::put('/{id}/complete-auto', [WarehouseFoamController::class, 'completeAuto'])->middleware('permission:warehouse-foam.update')->whereNumber('id')->name('complete-auto');
        Route::post('/{id}/issue', [WarehouseFoamController::class, 'issue'])->middleware('permission:warehouse-foam.issue')->whereNumber('id')->name('issue');
        Route::post('/{id}/undo-issue', [WarehouseFoamController::class, 'undoIssue'])->middleware('permission:warehouse-foam.undo-issue')->whereNumber('id')->name('undo-issue');
        Route::get('/export', [WarehouseFoamController::class, 'export'])->middleware('permission:warehouse-foam.export')->name('export');
        Route::get('/export/pdf', [WarehouseFoamController::class, 'exportPdf'])->middleware('permission:warehouse-foam.export')->name('pdf');
    });
    Route::prefix('warehouse-foam/summary')->name('warehouse-foam.summary.')->group(function (): void {
        Route::get('/', [WarehouseFoamSummaryController::class, 'index'])->middleware('permission:warehouse-foam-summary.view')->name('index');
        Route::get('/data', [WarehouseFoamSummaryController::class, 'data'])->middleware('permission:warehouse-foam-summary.view')->name('data');
        Route::get('/detail', [WarehouseFoamSummaryController::class, 'detail'])->middleware('permission:warehouse-foam-summary.view')->name('detail');
        Route::get('/correction-options', [WarehouseFoamSummaryController::class, 'correctionOptions'])->name('correction-options');
        Route::post('/correct', [WarehouseFoamSummaryController::class, 'correct'])->name('correct');
        Route::post('/threshold', [WarehouseFoamSummaryController::class, 'updateThreshold'])->name('threshold');
        Route::get('/export', [WarehouseFoamSummaryController::class, 'export'])->middleware('permission:warehouse-foam-summary.export')->name('export');
        Route::get('/export/pdf', [WarehouseFoamSummaryController::class, 'exportPdf'])->middleware('permission:warehouse-foam-summary.export')->name('pdf');
    });
    Route::prefix('warehouse-scrim')->name('warehouse-scrim.')->group(function (): void {
        Route::get('/', [WarehouseScrimController::class, 'index'])->middleware('permission:warehouse-scrim.view')->name('index');
        Route::get('/data', [WarehouseScrimController::class, 'data'])->middleware('permission:warehouse-scrim.view')->name('data');
        Route::get('/{id}/movements', [WarehouseScrimController::class, 'movements'])->middleware('permission:warehouse-scrim.view')->whereNumber('id')->name('movements');
        Route::put('/{id}/location', [WarehouseScrimController::class, 'updateLocation'])->middleware('permission:warehouse-scrim.update')->whereNumber('id')->name('update-location');
        Route::put('/{id}/complete-auto', [WarehouseScrimController::class, 'completeAuto'])->middleware('permission:warehouse-scrim.update')->whereNumber('id')->name('complete-auto');
        Route::get('/export', [WarehouseScrimController::class, 'export'])->middleware('permission:warehouse-scrim.export')->name('export');
        Route::get('/export/pdf', [WarehouseScrimController::class, 'exportPdf'])->middleware('permission:warehouse-scrim.export')->name('pdf');
    });
    Route::prefix('warehouse-scrim/summary')->name('warehouse-scrim.summary.')->group(function (): void {
        Route::get('/', [WarehouseScrimSummaryController::class, 'index'])->middleware('permission:warehouse-scrim-summary.view')->name('index');
        Route::get('/data', [WarehouseScrimSummaryController::class, 'data'])->middleware('permission:warehouse-scrim-summary.view')->name('data');
        Route::get('/detail', [WarehouseScrimSummaryController::class, 'detail'])->middleware('permission:warehouse-scrim-summary.view')->name('detail');
        Route::get('/correction-options', [WarehouseScrimSummaryController::class, 'correctionOptions'])->name('correction-options');
        Route::post('/correct', [WarehouseScrimSummaryController::class, 'correct'])->name('correct');
        Route::post('/threshold', [WarehouseScrimSummaryController::class, 'updateThreshold'])->name('threshold');
        Route::get('/export', [WarehouseScrimSummaryController::class, 'export'])->middleware('permission:warehouse-scrim-summary.export')->name('export');
        Route::get('/export/pdf', [WarehouseScrimSummaryController::class, 'exportPdf'])->middleware('permission:warehouse-scrim-summary.export')->name('pdf');
    });
    Route::prefix('warehouse-wip')->name('warehouse-wip.')->group(function (): void {
        Route::get('/', [WarehouseWipController::class, 'index'])->middleware('permission:warehouse-wip.view')->name('index');
        Route::get('/data', [WarehouseWipController::class, 'data'])->middleware('permission:warehouse-wip.view')->name('data');
        Route::get('/{id}/movements', [WarehouseWipController::class, 'movements'])->middleware('permission:warehouse-wip.view')->whereNumber('id')->name('movements');
        Route::get('/{id}/materials', [WarehouseWipController::class, 'materials'])->middleware('permission:warehouse-wip.view')->whereNumber('id')->name('materials');
        Route::put('/{id}/location', [WarehouseWipController::class, 'updateLocation'])->middleware('permission:warehouse-wip.update')->whereNumber('id')->name('update-location');
        Route::post('/{id}/adjust', [WarehouseWipController::class, 'adjust'])->middleware('permission:warehouse-wip.update')->whereNumber('id')->name('adjust');
        Route::put('/{id}/complete-auto', [WarehouseWipController::class, 'completeAuto'])->middleware('permission:warehouse-wip.update')->whereNumber('id')->name('complete-auto');
        Route::get('/export', [WarehouseWipController::class, 'export'])->middleware('permission:warehouse-wip.export')->name('export');
        Route::get('/export/pdf', [WarehouseWipController::class, 'exportPdf'])->middleware('permission:warehouse-wip.export')->name('pdf');
    });
    Route::prefix('warehouse-wip/summary')->name('warehouse-wip.summary.')->group(function (): void {
        Route::get('/', [WarehouseWipSummaryController::class, 'index'])->middleware('permission:warehouse-wip-summary.view')->name('index');
        Route::get('/data', [WarehouseWipSummaryController::class, 'data'])->middleware('permission:warehouse-wip-summary.view')->name('data');
        Route::get('/detail', [WarehouseWipSummaryController::class, 'detail'])->middleware('permission:warehouse-wip-summary.view')->name('detail');
        Route::get('/export', [WarehouseWipSummaryController::class, 'export'])->middleware('permission:warehouse-wip-summary.export')->name('export');
        Route::get('/export/pdf', [WarehouseWipSummaryController::class, 'exportPdf'])->middleware('permission:warehouse-wip-summary.export')->name('pdf');
    });
    Route::prefix('warehouse-finish-good')->name('warehouse-finish-good.')->group(function (): void {
        Route::get('/', [WarehouseFinishGoodController::class, 'index'])->middleware('permission:finish-good.view')->name('index');
        Route::get('/data', [WarehouseFinishGoodController::class, 'data'])->middleware('permission:finish-good.view')->name('data');
        Route::get('/{id}/movements', [WarehouseFinishGoodController::class, 'movements'])->middleware('permission:finish-good.view')->whereNumber('id')->name('movements');
        Route::put('/{id}/quality', [WarehouseFinishGoodController::class, 'updateQuality'])->middleware('permission:finish-good.update-quality')->whereNumber('id')->name('quality');
        Route::post('/{id}/adjust', [WarehouseFinishGoodController::class, 'adjust'])->middleware('permission:finish-good.adjust')->whereNumber('id')->name('adjust');
        Route::put('/{id}/location', [WarehouseFinishGoodController::class, 'updateLocation'])->middleware('permission:finish-good.adjust')->whereNumber('id')->name('update-location');
        Route::get('/{id}/label', [WarehouseFinishGoodController::class, 'label'])->middleware('permission:finish-good.label')->whereNumber('id')->name('label');
        Route::get('/export', [WarehouseFinishGoodController::class, 'export'])->middleware('permission:finish-good.view')->name('export');
        Route::get('/export/pdf', [WarehouseFinishGoodController::class, 'exportPdf'])->middleware('permission:finish-good.view')->name('pdf');
        Route::get('/shipping', [WarehouseFinishGoodController::class, 'shipping'])->middleware('permission:finish-good.view')->name('shipping');
        Route::get('/shipping/data', [WarehouseFinishGoodController::class, 'shipmentData'])->middleware('permission:finish-good.view')->name('shipping.data');
        Route::post('/shipping/lookup', [WarehouseFinishGoodController::class, 'lookup'])->middleware('permission:finish-good.ship')->name('shipping.lookup');
        Route::post('/shipping', [WarehouseFinishGoodController::class, 'ship'])->middleware('permission:finish-good.ship')->name('shipping.store');
        Route::get('/shipping/export', [WarehouseFinishGoodController::class, 'exportShipments'])->middleware('permission:finish-good.view')->name('shipping.export');
        Route::get('/shipping/export/pdf', [WarehouseFinishGoodController::class, 'exportShipmentsPdf'])->middleware('permission:finish-good.view')->name('shipping.pdf');
    });
    Route::prefix('warehouse-finish-good/summary')->name('warehouse-finish-good.summary.')->group(function (): void {
        Route::get('/', [WarehouseFinishGoodSummaryController::class, 'index'])->middleware('permission:finish-good-summary.view')->name('index');
        Route::get('/data', [WarehouseFinishGoodSummaryController::class, 'data'])->middleware('permission:finish-good-summary.view')->name('data');
        Route::get('/export', [WarehouseFinishGoodSummaryController::class, 'export'])->middleware('permission:finish-good-summary.view')->name('export');
        Route::get('/export/pdf', [WarehouseFinishGoodSummaryController::class, 'exportPdf'])->middleware('permission:finish-good-summary.view')->name('pdf');
    });
    // join-wip
    Route::get('/join-wip', [SchWipController::class, 'index'])->middleware('permission:join-wip.view')->name('join-wip');
    Route::get('/production/join-wip', [JoinWipController::class, 'index'])->middleware('permission:join-wip.view')->name('join-wip.index');
    Route::post('/production/join-wip/schedule', [JoinWipController::class, 'schedule'])->middleware('permission:join-wip.view')->name('join-wip.schedule');
    Route::post('/production/join-wip/revision', [JoinWipController::class, 'revision'])->middleware('permission:join-wip.view')->name('join-wip.revision');
    Route::get('/production/join-wip/rolls/{schJoinWip}', [JoinWipController::class, 'rolls'])
        ->middleware('permission:join-wip.entry')->whereNumber('schJoinWip')->name('join-wip.rolls');
    Route::post('/production/join-wip/entries', [JoinWipController::class, 'storeEntry'])
        ->middleware('permission:join-wip.entry')->name('join-wip.entry.store');
    Route::get('/production/join-wip/rows/{schJoinWip}/history', [JoinWipController::class, 'history'])
        ->middleware('permission:join-wip.view')->whereNumber('schJoinWip')->name('join-wip.history');
    Route::put('/production/join-wip/entries/{entry}', [JoinWipController::class, 'updateEntry'])
        ->middleware('permission:join-wip.entry')->whereNumber('entry')->name('join-wip.entry.update');
    Route::post('/production/join-wip/entries/{entry}/defects', [JoinWipController::class, 'storeDefects'])
        ->middleware('permission:join-wip.defect')->whereNumber('entry')->name('join-wip.defect.store');
    Route::put('/production/join-wip/entries/{entry}/defects', [JoinWipController::class, 'updateDefects'])
        ->middleware('permission:join-wip.defect')->whereNumber('entry')->name('join-wip.defect.update');
    Route::post('/production/join-wip/entries/{entry}/late-defects', [JoinWipController::class, 'storeLateDefects'])
        ->middleware('permission:join-wip.defect')->whereNumber('entry')->name('join-wip.defect.late');
    Route::delete('/production/join-wip/entries/{entry}', [JoinWipController::class, 'destroyEntry'])
        ->middleware('permission:join-wip.delete')->whereNumber('entry')->name('join-wip.entry.destroy');
    Route::prefix('production/join-fabric')->name('join-fabric.')->group(function (): void {
        Route::get('/', [JoinFabricController::class, 'index'])->middleware('permission:join-fabric.view')->name('index');
        Route::post('/resolve', [JoinFabricController::class, 'resolve'])->middleware('permission:join-fabric.view')->name('resolve');
        Route::post('/revision', [JoinFabricController::class, 'revision'])->middleware('permission:join-fabric.view')->name('revision');
        Route::post('/scan/check', [JoinFabricController::class, 'checkDuplicate'])->middleware('permission:join-fabric.scan')->name('scan.check');
        Route::post('/scan/common/preview', [JoinFabricController::class, 'previewCommonScan'])->middleware('permission:join-fabric.scan')->name('scan.common.preview');
        Route::post('/trial/scan', [JoinFabricController::class, 'storeTrialQr'])->middleware('permission:join-fabric.urgent')->name('trial.scan');
        Route::post('/scan', [JoinFabricController::class, 'scan'])->middleware('permission:join-fabric.scan')->name('scan');
        Route::post('/scan/repair', [JoinFabricController::class, 'storeRepairScan'])->middleware('permission:join-fabric.scan')->name('scan.repair');
        Route::post('/manual', [JoinFabricController::class, 'storeManual'])->middleware('permission:join-fabric.scan')->name('manual.store');
        Route::put('/manual/{scan}', [JoinFabricController::class, 'updateManual'])->middleware('permission:join-fabric.scan')->whereNumber('scan')->name('manual.update');
        Route::delete('/manual/{scan}', [JoinFabricController::class, 'destroyManual'])->middleware('permission:join-fabric.scan-delete')->whereNumber('scan')->name('manual.destroy');
        Route::post('/urgent/{productUid}/position', [JoinFabricController::class, 'moveUrgentPosition'])->middleware('permission:join-fabric.urgent')->whereUuid('productUid')->name('urgent.position');
        Route::delete('/scan/{scan}', [JoinFabricController::class, 'destroy'])->middleware('permission:join-fabric.scan-delete')->whereNumber('scan')->name('scans.destroy');
    });
    // join-fabric
    Route::redirect('/join-fabric', '/production/join-fabric')->middleware('permission:join-fabric.view')->name('join-fabric');
    Route::get('/maketory', [MaketoryController::class, 'index'])->middleware('permission:maketory.view')->name('maketory');
    Route::get('/maketory/stats', [MaketoryController::class, 'stats'])->middleware('permission:maketory.view')->name('maketory.stats');
    Route::get('/maketory/records', [MaketoryController::class, 'records'])->middleware('permission:maketory.view')->name('maketory.records');
    Route::get('/maketory/export', [MaketoryController::class, 'export'])->middleware('permission:maketory.view')->name('maketory.export');
    Route::post('/maketory/scan', [MaketoryController::class, 'scan'])->middleware('permission:maketory.scan')->name('maketory.scan');

    // fabric recieving
    Route::get('/fabric-recieving', [SchWipController::class, 'index'])->middleware('permission:fabric-recieving.view')->name('fabric-recieving');
    // foam recieving
    Route::get('/foam-recieving', [SchWipController::class, 'index'])->middleware('permission:foam-recieving.view')->name('foam-recieving');
    // scrim recieving
    Route::get('/scrim-recieving', [SchWipController::class, 'index'])->middleware('permission:scrim-recieving.view')->name('scrim-recieving');

    Route::controller(RoleController::class)
        ->prefix('role')
        ->name('role.')
        ->group(function () {
            Route::get('/', 'index')->middleware('permission:role.view')->name('index');
            Route::post('/', 'store')->middleware('permission:role.create')->name('store');
            Route::put('/{role}', 'update')->middleware('permission:role.edit')->name('update');
            Route::delete('/{role}', 'destroy')->middleware('permission:role.delete')->name('destroy');
        });

    // Backup
    Route::get('/backup', [BackupController::class, 'index'])->middleware('permission:backup.view')->name('backup.index');
    Route::post('/backup/run', [BackupController::class, 'run'])->middleware('permission:backup.backup')->name('backup.run');
    Route::post('/backup/restore/{name}', [BackupController::class, 'restore'])->middleware('permission:backup.restore')->name('backup.restore');
    Route::delete('/backup/{name}', [BackupController::class, 'destroy'])->middleware('permission:backup.delete')->name('backup.destroy');
    Route::get('/version', [VersionController::class, 'index'])->name('settings.version');
    Route::get('/settings/schedule-mode', [ScheduleModeSettingController::class, 'show'])
        ->middleware('permission:sch-prod.create|sch-prod.edit')
        ->name('settings.schedule-mode.show');
    Route::put('/settings/schedule-mode', [ScheduleModeSettingController::class, 'update'])
        ->middleware('permission:sch-prod.create|sch-prod.edit')
        ->name('settings.schedule-mode.update');
});

require __DIR__ . '/auth.php';
