<?php

use App\Http\Controllers\DoctorController;
use App\Http\Controllers\ImagingController;
use App\Http\Controllers\LabController;
use App\Http\Controllers\LawController;
use App\Http\Controllers\MoneyController;
use App\Http\Controllers\OpenController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ReceptionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SerialController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SpecialController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\ThingsController;
use App\Http\Controllers\WardController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------- without an account
Route::middleware('throttle:open')->group(function () {
    Route::get('r/{token}', [OpenController::class, 'link'])->name('patient.link');
    Route::post('r/{token}', [OpenController::class, 'open'])->name('patient.open');
    Route::get('r/{token}/{report}', [OpenController::class, 'file'])->whereNumber('report')->name('patient.file');
    Route::get('v/{code}', [OpenController::class, 'check'])->name('report.check');
});
Route::get('tv/{key}', [OpenController::class, 'tv'])->name('tv');
Route::get('tv/{key}/now', [OpenController::class, 'tvData'])->name('tv.data');
Route::get('tv/{key}/sound/{name}', [OpenController::class, 'sound'])->name('tv.sound');
Route::get('fees/{key}', [OpenController::class, 'fees'])->name('fees');
Route::middleware('throttle:open')->group(function () {
    Route::get('s/{key}', [SerialController::class, 'page'])->name('serial.page');
    Route::post('s/{key}', [SerialController::class, 'book'])->name('serial.book');
    Route::get('q/{token}', [SerialController::class, 'mine'])->name('serial.mine');
    Route::post('q/{token}', [SerialController::class, 'cancel'])->name('serial.cancel');
});

// ---------------------------------------------------------------- signing in, on the website
Route::get('login', [SessionController::class, 'login'])->name('login');
Route::get('sso', [SessionController::class, 'sso'])->name('sso');
Route::get('join/{token}', [SessionController::class, 'invitation'])->name('invitation');
Route::get('app.webmanifest', [OpenController::class, 'manifest']);
Route::get('mark/{main}-{accent}.svg', [OpenController::class, 'mark'])->where(['main' => '[a-fA-F0-9]{6}', 'accent' => '[a-fA-F0-9]{6}']);
Route::get('brand/fonts.css', [OpenController::class, 'fonts']);
Route::get('brand/{name}', [OpenController::class, 'picture'])->where('name', '[a-f0-9]{32}\.(png|svg)');
Route::get('demo/{role?}', [PageController::class, 'demo'])->middleware('throttle:30,1')->name('demo');

Route::middleware('work')->group(function () {
    Route::get('/', [SessionController::class, 'start'])->name('home');
    Route::post('logout', [SessionController::class, 'logout'])->name('logout');
    Route::post('org', [SessionController::class, 'change'])->name('org.change');
    Route::get('setup', [PageController::class, 'setup'])->middleware('work:settings')->name('setup');
    Route::get('settings/{part?}', [PageController::class, 'settings'])->name('settings');
    Route::get('learn/{desk?}', [PageController::class, 'learn'])->name('learn');
    Route::get('desk/{desk}', [PageController::class, 'desk'])->name('desk');

    Route::prefix('api')->group(function () {
        Route::name('pin.')->group(function () {
            Route::get('people', [SessionController::class, 'people'])->name('people');
            Route::post('lock', [SessionController::class, 'lock'])->name('lock');
            Route::post('enter', [SessionController::class, 'enter'])->name('enter');
        });
        Route::post('pin', [SessionController::class, 'pin']);
        Route::post('locale', [SessionController::class, 'locale']);
        Route::post('pair', [SessionController::class, 'pair'])->middleware('work:settings|staff|bill.approve');

        Route::get('support', [SettingsController::class, 'support'])->middleware('work:settings');
        Route::post('support', [SettingsController::class, 'allowSupport'])->middleware('work:settings');
        Route::get('machine-maps', [SettingsController::class, 'machineMaps'])->middleware('work:machine.manage');
        Route::post('machines/{id}/map', [SettingsController::class, 'useMachineMap'])->middleware('work:machine.manage');

        // reception
        Route::middleware('work:bill.create|bill.view|deliver')->group(function () {
            Route::get('catalogue', [ReceptionController::class, 'catalogue']);
            Route::get('bills', [ReceptionController::class, 'index']);
            Route::post('gift', [ReceptionController::class, 'gift']);
            Route::get('cards/{code}', [ReceptionController::class, 'card']);
            Route::get('bills/{id}', [ReceptionController::class, 'get'])->whereNumber('id');
            Route::get('find', [ReceptionController::class, 'find']);
            Route::get('bills/{bill}/receipt', [ReportController::class, 'receipt'])->whereNumber('bill');
        });
        Route::get('bills/{bill}/labels', [ReportController::class, 'labels'])->middleware('work:bill.create|sample.take|sample.receive');
        Route::post('bills', [ReceptionController::class, 'store'])->middleware('work:bill.create');
        Route::post('bills/{id}/pay', [ReceptionController::class, 'pay'])->middleware('work:pay');
        Route::post('bills/{id}/cancel', [ReceptionController::class, 'askCancel'])->middleware('work:bill.ask|bill.cancel');
        Route::post('bills/{id}/refund', [ReceptionController::class, 'refund'])->middleware('work:bill.cancel|bill.refund');
        Route::post('bills/{bill}/link', [ReportController::class, 'newLink'])->middleware('work:deliver');
        Route::get('asks', [ReceptionController::class, 'asks'])->middleware('work:bill.approve');
        Route::post('asks/{id}', [ReceptionController::class, 'decide'])->middleware('work:bill.approve');
        Route::get('patients', [ReceptionController::class, 'patients'])->middleware('work:patient.view');
        Route::post('patients/{id?}', [ReceptionController::class, 'savePatient'])->whereNumber('id')->middleware('work:patient.write');
        Route::post('patients/merge', [ReceptionController::class, 'merge'])->middleware('work:patient.write');
        Route::post('patients/{id}/separate', [ReceptionController::class, 'separate'])->middleware('work:patient.write');
        Route::middleware('work:shift')->group(function () {
            Route::get('shift', [ReceptionController::class, 'shift']);
            Route::post('shift', [ReceptionController::class, 'openShift']);
            Route::post('shift/{id}/close', [ReceptionController::class, 'closeShift']);
        });
        Route::middleware('work:bill.create|sample.take|serial|imaging.take')->group(function () {
            Route::get('queue', [ReceptionController::class, 'queue']);
            Route::post('queue/{line}', [ReceptionController::class, 'token']);
            Route::post('queue/{line}/next', [ReceptionController::class, 'nextToken']);
        });

        // samples and laboratory
        Route::middleware('work:sample.view')->group(function () {
            Route::get('samples', [LabController::class, 'samples']);
            Route::get('samples/{barcode}', [LabController::class, 'scan'])->where('barcode', '[0-9]+');
        });
        Route::post('samples/{barcode}/{step}', [LabController::class, 'step'])->where('barcode', '[0-9]+')->middleware('work:sample.take|sample.receive');
        Route::middleware('work:result.write')->group(function () {
            Route::get('stored', [LabController::class, 'stored']);
            Route::get('rack', [LabController::class, 'rack']);
            Route::get('outside', [LabController::class, 'outsideLabs']);
            Route::get('orders/{id}', [LabController::class, 'order'])->whereNumber('id');
            Route::post('orders/{id}/results', [LabController::class, 'enter']);
            Route::post('orders/{id}/verify', [LabController::class, 'verify'])->middleware('work:result.verify');
            Route::post('orders/{id}/repeat', [LabController::class, 'repeat']);
            Route::post('orders/{id}/outside', [LabController::class, 'sendOutside']);
            Route::post('results/{id}/checked', [LabController::class, 'acceptDelta'])->middleware('work:result.verify');
            Route::get('machines', [LabController::class, 'machines']);
            Route::get('machine-results', [LabController::class, 'machineResults']);
            Route::post('machine-results/{id}/{what}', [LabController::class, 'handle'])->whereIn('what', ['accept', 'dismiss']);
            Route::post('machines/{id}/message', [LabController::class, 'message']);
        });
        Route::middleware('work:qc.run')->group(function () {
            Route::get('machines/{machine}/controls', [LabController::class, 'controls']);
            Route::post('machines/{machine}/controls', [LabController::class, 'runControl']);
            Route::post('control-runs/{run}/fix', [LabController::class, 'fixControl']);
        });
        Route::get('criticals', [LabController::class, 'criticals'])->middleware('work:critical');
        Route::post('criticals/{id}/call', [LabController::class, 'call'])->middleware('work:critical');

        // verify, sign, hand over
        Route::middleware('work:report.approve')->group(function () {
            Route::get('sign', [ReportController::class, 'waiting']);
            Route::get('sign/{id}', [ReportController::class, 'review'])->whereNumber('id');
            Route::get('sign/{id}/paper', [ReportController::class, 'preview'])->whereNumber('id');
            Route::post('sign/{id}', [ReportController::class, 'approve']);
            Route::post('reports/{id}/correct', [ReportController::class, 'correct']);
            Route::post('reports/{id}/withdraw', [ReportController::class, 'withdraw']);
        });
        Route::middleware('work:deliver')->group(function () {
            Route::get('delivery/{bill}', [ReportController::class, 'delivery'])->whereNumber('bill');
            Route::get('ready', [ReportController::class, 'ready']);
            Route::get('to-tell', [ReportController::class, 'toTell']);
            Route::post('to-tell/{id}', [ReportController::class, 'told']);
            Route::post('deliver', [ReportController::class, 'deliver']);
        });
        Route::middleware('work:deliver|report.approve')->group(function () {
            Route::get('reports/print', [ReportController::class, 'print']);
            Route::get('reports/{id}/scan', [ReportController::class, 'scan'])->whereNumber('id');
            Route::post('scans', [ReportController::class, 'addScan']);
            Route::post('reports/{id}/signed', [ReportController::class, 'signed']);
        });

        // imaging
        Route::prefix('imaging')->group(function () {
            Route::middleware('work:imaging.view|imaging.own')->group(function () {
                Route::get('/', [ImagingController::class, 'index']);
                Route::get('{id}', [ImagingController::class, 'show'])->whereNumber('id');
                Route::get('{id}/pictures/{no}', [ImagingController::class, 'picture'])->whereNumber(['id', 'no']);
            });
            Route::post('{id}/schedule', [ImagingController::class, 'schedule'])->middleware('work:imaging.take|imaging.view');
            Route::post('{id}/take', [ImagingController::class, 'take'])->middleware('work:imaging.take|imaging.write');
            Route::middleware('work:imaging.write')->post('{id}', [ImagingController::class, 'write']);
            Route::middleware('work:imaging.write|imaging.take')->group(function () {
                Route::post('{id}/pictures', [ImagingController::class, 'addPicture']);
                Route::post('{id}/pictures/{no}/drop', [ImagingController::class, 'dropPicture'])->whereNumber('no');
            });
        });
        Route::get('earnings', [ImagingController::class, 'earnings'])->middleware('work:earnings.own');

        // work with a form of its own
        Route::middleware('work:result.write|report.approve')->group(function () {
            Route::get('orders/{id}/special', [SpecialController::class, 'special']);
            Route::post('orders/{id}/culture', [SpecialController::class, 'culture']);
            Route::post('orders/{id}/tissue', [SpecialController::class, 'tissue']);
            Route::post('orders/{id}/tissue/picture', [SpecialController::class, 'tissuePicture']);
            Route::post('orders/{id}/paper', [SpecialController::class, 'addPaper']);
        });
        Route::get('papers/{id}', [SpecialController::class, 'paper'])->whereNumber('id');
        Route::get('homes', [SpecialController::class, 'homes'])->middleware('work:sample.take');
        Route::post('bills/{id}/home', [SpecialController::class, 'planHome'])->middleware('work:bill.create');
        Route::post('homes/{id}', [SpecialController::class, 'endHome'])->middleware('work:sample.take');
        Route::middleware('work:books.view|bill.approve')->group(function () {
            Route::get('companies', [SpecialController::class, 'companies']);
            Route::get('companies/{id}/statement', [SpecialController::class, 'statement']);
            Route::post('companies/{id}/receive', [SpecialController::class, 'receive'])->middleware('work:pay');
        });

        // serials and doctors
        Route::middleware('work:serial')->group(function () {
            Route::get('serials', [DoctorController::class, 'board']);
            Route::post('serials', [DoctorController::class, 'book']);
            Route::post('serials/{id}/step', [DoctorController::class, 'step']);
            Route::post('doctors/{id}/late', [DoctorController::class, 'late']);
        });
        Route::middleware('work:bill.create')->group(function () {
            Route::get('doctor-todo', [DoctorController::class, 'todo']);
            Route::post('follow/{id}', [DoctorController::class, 'told']);
        });
        Route::middleware('work:visit')->group(function () {
            Route::get('test-names', [DoctorController::class, 'tests']);
            Route::get('doctor', [DoctorController::class, 'mine']);
            Route::post('doctor', [DoctorController::class, 'saveOwn']);
            Route::post('visits/open/{serial}', [DoctorController::class, 'open']);
            Route::post('visits/{id}', [DoctorController::class, 'save'])->whereNumber('id');
            Route::get('visits/{id}/paper', [DoctorController::class, 'prescription']);
            Route::get('visits/report/{id}', [DoctorController::class, 'report']);
        });

        // stock
        Route::middleware('work:stock|stock.use')->prefix('stock')->group(function () {
            Route::get('/', [StockController::class, 'index']);
            Route::post('items/{item}/take', [StockController::class, 'take']);
            Route::post('lots/{id}/open', [StockController::class, 'open']);
            Route::get('waste', [StockController::class, 'waste']);
        });
        Route::middleware('work:stock')->prefix('stock')->group(function () {
            Route::get('items/{item}/match', [StockController::class, 'match']);
            Route::post('items/{item}/count', [StockController::class, 'count']);
            Route::get('purchases', [StockController::class, 'purchases']);
            Route::post('purchases', [StockController::class, 'buy']);
            Route::post('suppliers/{supplier}/pay', [StockController::class, 'pay']);
        });
        Route::get('stock/contracts', [StockController::class, 'contracts'])->middleware('work:profit.view');

        Route::post('practice', [PageController::class, 'practice'])->middleware(['work:sample.take|result.write', 'throttle:20,1']);

        // the page of the owner
        Route::prefix('overview')->group(function () {
            Route::get('today', [OverviewController::class, 'today'])->middleware('work:overview');
            Route::get('words', [OverviewController::class, 'words'])->middleware('work:overview');
            Route::get('times', [OverviewController::class, 'times'])->middleware('work:overview|qc.manage');
            Route::get('quality', [OverviewController::class, 'quality'])->middleware('work:overview|qc.manage');
            Route::get('income', [OverviewController::class, 'income'])->middleware('work:profit.view');
        });

        // money
        Route::prefix('money')->group(function () {
            Route::get('here', [MoneyController::class, 'here']);
            Route::post('here', [MoneyController::class, 'clock']);
            Route::middleware('work:books.view')->group(function () {
                Route::get('today', [MoneyController::class, 'today']);
                Route::get('expenses', [MoneyController::class, 'expenses']);
                Route::get('books', [MoneyController::class, 'books']);
                Route::get('entries', [MoneyController::class, 'entries']);
                Route::get('partners', [MoneyController::class, 'partners']);
            });
            Route::middleware('work:books.write')->group(function () {
                Route::post('expenses', [MoneyController::class, 'expense']);
                Route::post('expenses/{id}/undo', [MoneyController::class, 'undoExpense']);
                Route::post('transfer', [MoneyController::class, 'transfer']);
                Route::post('settle/{type}/{id}', [MoneyController::class, 'settle']);
                Route::post('lock', [MoneyController::class, 'lock']);
                Route::post('partners/{id}', [MoneyController::class, 'partner']);
                Route::post('staff/{id}/advance', [MoneyController::class, 'advance']);
                Route::post('staff/{id}/salary', [MoneyController::class, 'salary']);
            });
            Route::get('tests', [MoneyController::class, 'tests'])->middleware('work:profit.view');
            Route::get('odd', [MoneyController::class, 'odd'])->middleware('work:audit');
            Route::get('sources', [MoneyController::class, 'sources'])->middleware('work:referral.view');
            Route::get('staff', [MoneyController::class, 'staff'])->middleware('work:staff|books.write');
            Route::post('staff/{id}/day', [MoneyController::class, 'attendance'])->middleware('work:staff');
        });

        // wards, operations and leaving
        Route::prefix('ward')->group(function () {
            Route::middleware('work:admit|ward.view|ward.order')->group(function () {
                Route::get('/', [WardController::class, 'index']);
                Route::get('admissions/{id}', [WardController::class, 'show']);
                Route::get('admissions/{id}/paper/{what}', [WardController::class, 'paper'])->whereIn('what', ['bill', 'wrist', 'consent', 'birth', 'discharge']);
                Route::get('packages/{id}', [WardController::class, 'package']);
                Route::get('operations', [WardController::class, 'operations'])->middleware('work:ward.view|ward.order');
                Route::post('admissions/{id}/consent', [WardController::class, 'consent']);
                Route::post('admissions/{id}/scan', [WardController::class, 'scan']);
            });
            Route::middleware('work:ward.write')->group(function () {
                Route::post('orders/{id}/give', [WardController::class, 'give']);
                Route::post('admissions/{id}/used', [WardController::class, 'used']);
            });
            Route::middleware('work:ward.write|ward.order')->group(function () {
                Route::get('items', [WardController::class, 'items']);
                Route::get('staff', [WardController::class, 'staff']);
                Route::post('admissions/{id}/write', [WardController::class, 'write']);
                Route::post('admissions/{id}/born', [WardController::class, 'born']);
                Route::post('operations/{id}/{what}', [WardController::class, 'operate'])->whereIn('what', ['start', 'finish', 'cancel']);
            });
            Route::middleware('work:ward.order')->group(function () {
                Route::post('admissions/{id}/orders', [WardController::class, 'order']);
                Route::post('orders/{id}/stop', [WardController::class, 'stop']);
                Route::post('admissions/{id}/discharge', [WardController::class, 'discharge']);
                Route::post('admissions/{id}/keep', [WardController::class, 'keep']);
            });
            Route::post('admissions/{id}/operations', [WardController::class, 'plan'])->middleware('work:ward.order|admit');
            Route::post('beds/{id}', [WardController::class, 'bed'])->middleware('work:admit|ward.write');
            Route::post('admissions/{id}/move', [WardController::class, 'move'])->middleware('work:admit|ward.write');
            Route::middleware('work:admit')->group(function () {
                Route::post('admissions', [WardController::class, 'admit']);
                Route::post('admissions/{id}/charge', [WardController::class, 'charge']);
                Route::post('admissions/{id}/discount', [WardController::class, 'discount'])->middleware('work:bill.discount');
                Route::post('charges/{id}/undo', [WardController::class, 'undo'])->middleware('work:bill.approve');
                Route::post('admissions/{id}/pay', [WardController::class, 'pay']);
                Route::post('admissions/{id}/settle', [WardController::class, 'settle']);
                Route::post('admissions/{id}/leave', [WardController::class, 'leave']);
            });
            Route::middleware('work:stock|licence|audit')->group(function () {
                Route::get('controlled', [WardController::class, 'controlled']);
                Route::get('medicines.xlsx', [WardController::class, 'export']);
            });
            Route::post('medicines', [WardController::class, 'import'])->middleware('work:stock');
        });

        // law, rights and exports
        Route::prefix('law')->group(function () {
            Route::middleware('work:licence')->group(function () {
                Route::get('/', [LawController::class, 'index']);
                Route::post('licences/{id}/paper', [LawController::class, 'licencePaper']);
                Route::get('licences/{id}/paper', [LawController::class, 'showLicence']);
                Route::get('inspection', [LawController::class, 'inspection']);
                Route::get('found', [LawController::class, 'found']);
                Route::post('found', [LawController::class, 'sent']);
                Route::get('found/sheet', [LawController::class, 'foundSheet']);
                Route::post('wishes/{id}', [LawController::class, 'answer']);
                Route::get('patients/{id}/file', [LawController::class, 'patientFile']);
            });
            Route::get('fees', [LawController::class, 'fees'])->middleware('work:settings|licence');
            Route::get('wishes', [LawController::class, 'wishes'])->middleware('work:licence|patient.write');
            Route::post('wishes', [LawController::class, 'wish'])->middleware('work:licence|patient.write');
            Route::get('views', [LawController::class, 'views'])->middleware('work:audit');
            Route::post('patients/{id}/known', [LawController::class, 'known'])->middleware('work:patient.write');
        });
        Route::get('export/{kind}', [LawController::class, 'export'])->middleware('work:export');

        // lists and settings
        Route::get('things/{name}', [ThingsController::class, 'index']);
        Route::post('things/{name}/{id?}', [ThingsController::class, 'save'])->whereNumber('id');
        Route::middleware('work:range.propose|range.approve|settings')->group(function () {
            Route::get('tests/{test}/fields', [SettingsController::class, 'fields']);
        });
        Route::post('fields/{field}/ranges', [SettingsController::class, 'proposeRange'])->middleware('work:range.propose');
        Route::post('ranges/{id}/approve', [SettingsController::class, 'approveRange'])->middleware('work:range.approve');
        Route::get('settings', [SettingsController::class, 'show'])->middleware('work:settings|qc.manage');
        Route::post('settings', [SettingsController::class, 'save'])->middleware('work:settings|qc.manage');
        Route::middleware('work:settings')->group(function () {
            Route::post('logo', [SettingsController::class, 'logo']);
            Route::post('sound', [SettingsController::class, 'sound']);
            Route::get('setup/tests', [SettingsController::class, 'catalogue']);
            Route::post('setup/tests', [SettingsController::class, 'install']);
            Route::post('setup/done', [SettingsController::class, 'finish']);
            Route::get('prices', [SettingsController::class, 'prices']);
            Route::post('prices', [SettingsController::class, 'savePrices']);
            Route::post('tests/{test}/fields/{id?}', [SettingsController::class, 'saveField']);
            Route::post('counters/{id?}', [SettingsController::class, 'counter']);
            Route::get('test-print', [SettingsController::class, 'testPrint']);
            Route::get('imports', [SettingsController::class, 'imports']);
            Route::post('imports', [SettingsController::class, 'import']);
            Route::post('imports/{id}/run', [SettingsController::class, 'runImport']);
            Route::post('imports/{id}/undo', [SettingsController::class, 'undoImport']);
        });
        Route::post('members/{member}/invite', [SettingsController::class, 'invite'])->middleware('work:staff');
        Route::middleware('work:machine.manage|qc.manage')->group(function () {
            Route::post('machines/{id}/pair', [SettingsController::class, 'pairMachine']);
            Route::get('machines/{id}/notes', [SettingsController::class, 'machineNotes']);
            Route::post('machines/{id}/notes', [SettingsController::class, 'machineNote']);
        });
    });
});
