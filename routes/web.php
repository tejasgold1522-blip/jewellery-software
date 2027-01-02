<?php

use App\Http\Controllers\AdminBranchController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillGeneratorController;
use App\Http\Controllers\BullionController;
use App\Http\Controllers\NonGstDataController;
use App\Http\Controllers\CustomOrderController;
use App\Http\Controllers\CustomerCrmController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GoldSchemeController;
use App\Http\Controllers\MetalRateController;
use App\Http\Controllers\NonGstController;
use App\Http\Controllers\OldGoldController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductInventoryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseSupplierController;
use App\Http\Controllers\QuickBillingController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\WorkshopController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\MovedToPrivateBook;
use App\Http\Middleware\NonGstSessionTimeout;
use Illuminate\Support\Facades\Route;

// Auth
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware(['auth', EnsureUserIsActive::class])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Module 4: Metal Rates
    Route::get('/rates', [MetalRateController::class, 'index'])->name('rates.index');
    Route::post('/rates', [MetalRateController::class, 'store'])->name('rates.store');
    Route::post('/rates/sync', [MetalRateController::class, 'syncLiveRates'])->name('rates.sync');
    Route::post('/rates/{metalRate}/approve', [MetalRateController::class, 'approve'])->name('rates.approve');
    Route::delete('/rates/{metalRate}', [MetalRateController::class, 'destroy'])->name('rates.destroy');

    // Modules 2, 3, 13, 14, 15: Products, Inventory, Labels, Stones, Hallmarking
    Route::get('/products', [ProductInventoryController::class, 'products'])->name('products.index');
    Route::post('/products', [ProductInventoryController::class, 'storeProduct'])->name('products.store');
    Route::delete('/products/{product}', [ProductInventoryController::class, 'destroyProduct'])->name('products.destroy');
    Route::get('/inventory', [ProductInventoryController::class, 'inventory'])->name('inventory.index');
    Route::post('/inventory', [ProductInventoryController::class, 'storeItem'])->name('inventory.store');
    Route::delete('/inventory/{inventoryItem}', [ProductInventoryController::class, 'destroyItem'])->name('inventory.destroy');
    Route::post('/inventory/transfer', [ProductInventoryController::class, 'transferStock'])->name('inventory.transfer');
    Route::post('/inventory/adjust', [ProductInventoryController::class, 'adjustStock'])->name('inventory.adjust');
    Route::get('/inventory/labels', [ProductInventoryController::class, 'labels'])->name('inventory.labels');
    Route::get('/stones-hallmark', [ProductInventoryController::class, 'stonesAndHallmarking'])->name('stones.hallmark');
    Route::post('/stones', [ProductInventoryController::class, 'storeStone'])->name('stones.store');
    Route::delete('/stones/{stone}', [ProductInventoryController::class, 'destroyStone'])->name('stones.destroy');
    Route::post('/hallmark', [ProductInventoryController::class, 'storeHallmark'])->name('hallmark.store');
    Route::delete('/hallmark/{hallmark}', [ProductInventoryController::class, 'destroyHallmark'])->name('hallmark.destroy');

    // Modules 5, 6, 17: POS, Billing, Price Engine, Returns
    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('/pos/calculate', [PosController::class, 'calculatePreview'])->name('pos.calculate');
    Route::post('/pos/checkout', [PosController::class, 'store'])->name('pos.store');
    Route::get('/quick-billing', [QuickBillingController::class, 'index'])->name('quick.index');
    Route::post('/quick-billing', [QuickBillingController::class, 'store'])->name('quick.store');
    Route::get('/quick-billing/print/{invoice}', [QuickBillingController::class, 'print'])->whereNumber('invoice')->name('quick.print');

    Route::get('/invoices', [PosController::class, 'invoices'])->name('pos.invoices');
    Route::get('/invoices/copies', \App\Http\Controllers\BillCopiesController::class)->name('pos.copies');
    Route::get('/invoices/{invoice}', [PosController::class, 'showInvoice'])->name('pos.invoice');
    Route::delete('/invoices/{invoice}', [PosController::class, 'destroyInvoice'])->name('pos.invoices.destroy');
    Route::post('/invoices/{invoice}/cancel', [PosController::class, 'cancelInvoice'])->name('pos.cancel');
    Route::post('/sales-returns', [PosController::class, 'storeReturn'])->name('pos.returns.store');
    Route::delete('/sales-returns/{salesReturn}', [PosController::class, 'destroyReturn'])->name('pos.returns.destroy');

    // Modules 7, 18, 24: CRM, Loyalty, Marketing
    Route::get('/customers', [CustomerCrmController::class, 'index'])->name('crm.index');
    Route::post('/customers', [CustomerCrmController::class, 'store'])->name('crm.store');
    Route::get('/customers/{customer}', [CustomerCrmController::class, 'show'])->name('crm.show');
    Route::delete('/customers/{customer}', [CustomerCrmController::class, 'destroyCustomer'])->name('crm.customers.destroy');
    Route::post('/customers/{customer}/loyalty', [CustomerCrmController::class, 'adjustLoyalty'])->name('crm.loyalty');
    Route::post('/customers/{customer}/receipts', [CustomerCrmController::class, 'storeReceipt'])->name('crm.receipts.store');
    Route::delete('/receipts/{receipt}', [CustomerCrmController::class, 'destroyReceipt'])->name('crm.receipts.destroy');
    Route::post('/campaigns', [CustomerCrmController::class, 'storeCampaign'])->name('crm.campaigns.store');
    Route::post('/campaigns/direct-greeting', [CustomerCrmController::class, 'sendDirectGreeting'])->name('crm.campaigns.direct');
    Route::delete('/campaigns/{campaign}', [CustomerCrmController::class, 'destroyCampaign'])->name('crm.campaigns.destroy');

    // Module 8: Old Gold Exchange & Purchase
    Route::get('/old-gold', [OldGoldController::class, 'index'])->name('old_gold.index');
    Route::post('/old-gold', [OldGoldController::class, 'store'])->name('old_gold.store');
    Route::delete('/old-gold/{oldGoldPurchase}', [OldGoldController::class, 'destroy'])->name('old_gold.destroy');
    Route::post('/old-gold/{oldGoldPurchase}/refinery', [OldGoldController::class, 'transferRefinery'])->name('old_gold.refinery');

    // Bullion desk: gold/silver sales, rate booking, cash & metal balances
    // Bullion is non-GST only: the main desk can bill (saved straight to the private book) but shows no
    // transactions or balances; ledgers live in Private Books (own password)
    Route::get('/bullion', [BullionController::class, 'index'])->name('bullion.index');
    Route::post('/bullion', [BullionController::class, 'store'])->name('bullion.store');
    Route::post('/bullion/opening', [BullionController::class, 'storeOpening'])->name('bullion.opening');
    Route::post('/bullion/party', [BullionController::class, 'storeParty'])->name('bullion.party.store');
    Route::get('/bullion/print/{entry}', [BullionController::class, 'printEntry'])->name('bullion.print');
    Route::get('/bullion/party/{customer}', fn ($customer) => redirect()->route('nongst.bullion.party', $customer))->whereNumber('customer')->name('bullion.party');

    // Module 9: Purchases & Suppliers
    Route::get('/purchases', [PurchaseSupplierController::class, 'index'])->name('purchases.index');
    Route::post('/suppliers', [PurchaseSupplierController::class, 'storeSupplier'])->name('suppliers.store');
    Route::delete('/suppliers/{supplier}', [PurchaseSupplierController::class, 'destroySupplier'])->name('suppliers.destroy');
    Route::post('/purchase-invoices', [PurchaseSupplierController::class, 'storePurchaseInvoice'])->name('purchases.store');
    Route::delete('/purchase-invoices/{purchaseInvoice}', [PurchaseSupplierController::class, 'destroyPurchaseInvoice'])->name('purchases.destroy');
    Route::post('/supplier-payments', [PurchaseSupplierController::class, 'paySupplier'])->name('suppliers.pay');

    // Modules 10, 11, 16: Manufacturing, Custom Orders, Repairs
    // Custom design orders live in the private book (nongst.orders.*); these addresses only lead there.
    // Still used here: the quick "add karigar" form and the thank you note on a printed GST bill.
    Route::middleware(MovedToPrivateBook::class)->group(function () {
        Route::get('/orders', [CustomOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/new', [CustomOrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [CustomOrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/{order}', [CustomOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::get('/orders/{order}/edit', [CustomOrderController::class, 'edit'])->whereNumber('order')->name('orders.edit');
        Route::put('/orders/{order}', [CustomOrderController::class, 'update'])->whereNumber('order')->name('orders.update');
        Route::post('/orders/{order}/pay', [CustomOrderController::class, 'pay'])->whereNumber('order')->name('orders.pay');
        Route::get('/orders/{order}/payments/{payment}/edit', [CustomOrderController::class, 'editPayment'])->whereNumber(['order', 'payment'])->name('orders.payments.edit');
        Route::put('/orders/{order}/payments/{payment}', [CustomOrderController::class, 'updatePayment'])->whereNumber(['order', 'payment'])->name('orders.payments.update');
        Route::delete('/orders/{order}/payments/{payment}', [CustomOrderController::class, 'destroyPayment'])->whereNumber(['order', 'payment'])->name('orders.payments.destroy');
        Route::post('/orders/{order}/status', [CustomOrderController::class, 'status'])->whereNumber('order')->name('orders.status');
        Route::post('/orders/{order}/fix-rate', [CustomOrderController::class, 'fixRate'])->whereNumber('order')->name('orders.fixrate');
        Route::post('/orders/{order}/photos', [CustomOrderController::class, 'addPhotos'])->whereNumber('order')->name('orders.photos');
        Route::get('/orders/{order}/photo/{index}', [CustomOrderController::class, 'photo'])->whereNumber(['order', 'index'])->name('orders.photo');
        Route::get('/orders/{order}/receipt', [CustomOrderController::class, 'receipt'])->whereNumber('order')->name('orders.receipt');
        Route::post('/orders/{order}/deliver', [CustomOrderController::class, 'deliver'])->whereNumber('order')->name('orders.deliver');
        Route::get('/orders/{order}/final-print', [CustomOrderController::class, 'finalPrint'])->whereNumber('order')->name('orders.finalprint');
        Route::delete('/orders/{order}', [CustomOrderController::class, 'destroy'])->whereNumber('order')->name('orders.destroy');
        Route::get('/orders/karigars', [CustomOrderController::class, 'karigars'])->name('orders.karigars');
        Route::get('/orders/karigars/print', [CustomOrderController::class, 'karigarsPrint'])->name('orders.karigars.print');
        Route::get('/orders/karigars/{karigar}/ledger', [CustomOrderController::class, 'karigarLedger'])->whereNumber('karigar')->name('orders.karigars.ledger');
        Route::post('/orders/karigars', [CustomOrderController::class, 'storeKarigar'])->withoutMiddleware(MovedToPrivateBook::class)->name('orders.karigars.store');
        Route::put('/orders/karigars/{karigar}', [CustomOrderController::class, 'updateKarigar'])->whereNumber('karigar')->name('orders.karigars.update');
        Route::post('/orders/{order}/assign', [CustomOrderController::class, 'assign'])->whereNumber('order')->name('orders.assign');
        Route::get('/orders/{order}/karigar-slip', [CustomOrderController::class, 'jobSlip'])->whereNumber('order')->name('orders.jobslip');
        Route::post('/orders/{order}/hallmark', [CustomOrderController::class, 'sendToHallmark'])->whereNumber('order')->name('orders.hallmark');
        Route::post('/orders/{order}/hallmark/back', [CustomOrderController::class, 'hallmarkBack'])->whereNumber('order')->name('orders.hallmark.back');
        Route::get('/orders/{order}/hallmark-slip', [CustomOrderController::class, 'hallmarkSlip'])->whereNumber('order')->name('orders.hallmarkslip');
        Route::get('/orders/{order}/whatsapp-ready', [CustomOrderController::class, 'whatsappReady'])->whereNumber('order')->name('orders.whatsapp.ready');
        Route::get('/orders/{order}/whatsapp-karigar', [CustomOrderController::class, 'whatsappKarigar'])->whereNumber('order')->name('orders.whatsapp.karigar');
        Route::get('/orders/{order}/whatsapp-thanks', [CustomOrderController::class, 'whatsappThanks'])->whereNumber('order')->withoutMiddleware(MovedToPrivateBook::class)->name('orders.whatsapp.thanks');
        Route::post('/orders/{order}/metal', [CustomOrderController::class, 'metal'])->whereNumber('order')->name('orders.metal');
        Route::post('/orders/{order}/samples', [CustomOrderController::class, 'giveSample'])->whereNumber('order')->name('orders.samples.store');
        Route::post('/orders/{order}/samples/{sample}/return', [CustomOrderController::class, 'returnSample'])->whereNumber(['order', 'sample'])->name('orders.samples.return');
        Route::delete('/orders/{order}/samples/{sample}', [CustomOrderController::class, 'destroySample'])->whereNumber(['order', 'sample'])->name('orders.samples.destroy');
        Route::get('/orders/{order}/metal/{move}', [CustomOrderController::class, 'voucher'])->whereNumber(['order', 'move'])->name('orders.voucher');
        Route::delete('/orders/{order}/metal/{move}', [CustomOrderController::class, 'destroyMove'])->whereNumber(['order', 'move'])->name('orders.metal.destroy');
    });

    Route::get('/workshop', [WorkshopController::class, 'index'])->name('workshop.index');
    Route::post('/manufacturing', [WorkshopController::class, 'storeManufacturing'])->name('workshop.mfg.store');
    Route::post('/manufacturing/{order}/stage', [WorkshopController::class, 'updateManufacturingStage'])->name('workshop.mfg.stage');
    Route::delete('/manufacturing/{order}', [WorkshopController::class, 'destroyManufacturing'])->name('workshop.mfg.destroy');
    Route::post('/repairs', [WorkshopController::class, 'storeRepair'])->name('workshop.repair.store');
    Route::post('/repairs/{repairJob}/status', [WorkshopController::class, 'updateRepairStatus'])->name('workshop.repair.status');
    Route::delete('/repairs/{repairJob}', [WorkshopController::class, 'destroyRepair'])->name('workshop.repair.destroy');

    // Module 12: Gold Savings Schemes
    Route::get('/schemes', [GoldSchemeController::class, 'index'])->name('schemes.index');
    Route::get('/schemes/scan', [GoldSchemeController::class, 'scan'])->name('schemes.scan');
    Route::get('/schemes/{scheme}', [GoldSchemeController::class, 'show'])->whereNumber('scheme')->name('schemes.show');
    Route::get('/schemes/{scheme}/label', [GoldSchemeController::class, 'label'])->name('schemes.label');
    Route::get('/schemes/{scheme}/card', [GoldSchemeController::class, 'card'])->name('schemes.card');
    Route::post('/schemes/{scheme}/collect', [GoldSchemeController::class, 'collect'])->name('schemes.collect');
    Route::get('/schemes/receipt/{installment}', [GoldSchemeController::class, 'receipt'])->name('schemes.receipt');
    Route::post('/schemes', [GoldSchemeController::class, 'store'])->name('schemes.store');
    Route::delete('/schemes/{scheme}', [GoldSchemeController::class, 'destroy'])->name('schemes.destroy');
    Route::post('/schemes/installments/{installment}/pay', [GoldSchemeController::class, 'payInstallment'])->name('schemes.pay');

    // Module 19: Accounts & Finance
    Route::get('/finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::get('/finance/gst', [FinanceController::class, 'gst'])->name('finance.gst');
    Route::get('/finance/gst-sales-report', [FinanceController::class, 'gstSalesReport'])->name('finance.gst-sales');
    Route::post('/finance/vouchers', [FinanceController::class, 'storeVoucher'])->name('finance.vouchers.store');
    Route::delete('/finance/vouchers/{voucher}', [FinanceController::class, 'destroyVoucher'])->name('finance.vouchers.destroy');
    Route::post('/finance/expenses', [FinanceController::class, 'storeExpense'])->name('finance.expenses.store');
    Route::delete('/finance/expenses/{expense}', [FinanceController::class, 'destroyExpense'])->name('finance.expenses.destroy');

    // Modules 20, 21, 22, 23: Staff, Branches, Security/Approvals, BI Reports
    Route::get('/staff', [AdminBranchController::class, 'staff'])->name('admin.staff');
    Route::post('/staff', [AdminBranchController::class, 'storeStaff'])->name('admin.staff.store');
    Route::delete('/staff/{user}', [AdminBranchController::class, 'destroyStaff'])->name('admin.staff.destroy');
    Route::post('/staff/attendance', [AdminBranchController::class, 'markAttendance'])->name('admin.attendance');

    // Daily-wage employees: weekly attendance, payment and vouchers
    Route::prefix('wages')->name('wages.')->controller(\App\Http\Controllers\WageController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'save')->name('save');
        Route::get('/register', 'register')->name('register');
        Route::get('/calendar', 'calendar')->name('calendar');
        Route::post('/calendar/{worker}', 'saveCalendar')->name('calendar.save');
        Route::get('/vouchers', 'vouchers')->name('vouchers');
        Route::get('/vouchers/print', 'printVouchers')->name('print');
        Route::post('/vouchers/{voucher}/cancel', 'cancel')->name('cancel');
        Route::get('/vouchers/{voucher}/signed', 'signed')->name('signed');
        Route::post('/vouchers/{voucher}/signed', 'storeSigned')->name('signed.store');
        Route::post('/workers', 'storeWorker')->name('workers.store');
        Route::put('/workers/{worker}', 'updateWorker')->name('workers.update');
    });
    Route::get('/branches', [AdminBranchController::class, 'branches'])->name('admin.branches');
    Route::post('/branches', [AdminBranchController::class, 'storeBranch'])->name('admin.branches.store');
    Route::put('/branches/{branch}', [AdminBranchController::class, 'updateBranch'])->name('admin.branches.update');
    Route::post('/branches/{branch}/head-office', [AdminBranchController::class, 'makeHeadOffice'])->name('admin.branches.headoffice');
    Route::delete('/branches/{branch}', [AdminBranchController::class, 'destroyBranch'])->name('admin.branches.destroy');
    Route::get('/security', [AdminBranchController::class, 'securityAndApprovals'])->name('admin.security');
    Route::post('/approvals/{approval}/decide', [AdminBranchController::class, 'decideApproval'])->name('admin.approvals.decide');
    Route::get('/reports', [AdminBranchController::class, 'reports'])->name('admin.reports');

    // Showroom & Business Settings
    // Signed-in user's own details and password
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->middleware('throttle:10,1')->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:10,1')->name('profile.password');

    Route::get('/phone-app', [\App\Http\Controllers\PhoneSyncController::class, 'index'])->name('phone.index');
    Route::post('/phone-app/pairing', [\App\Http\Controllers\PhoneSyncController::class, 'startPairing'])->name('phone.pairing');
    Route::delete('/phone-app/phones/{phone}', [\App\Http\Controllers\PhoneSyncController::class, 'revoke'])->name('phone.revoke');
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
});

// Standalone non-GST panel: own login (separate password), independent of staff accounts
Route::prefix('nongst')->name('nongst.')->group(function () {
    Route::get('/login', [NonGstController::class, 'showLogin'])->name('login');
    Route::post('/login', [NonGstController::class, 'login'])->middleware('throttle:10,1')->name('login.post');

    Route::middleware(['auth:nongst', NonGstSessionTimeout::class])->group(function () {
        Route::post('/logout', [NonGstController::class, 'logout'])->name('logout');
        Route::get('/', [NonGstController::class, 'dashboard'])->name('dashboard');
        Route::get('/heatmap', \App\Http\Controllers\SalesHeatmapController::class)->name('heatmap');
        Route::get('/billing', [NonGstController::class, 'pos'])->name('pos');
        Route::post('/billing', [NonGstController::class, 'storePos'])->name('pos.store');
        Route::get('/bills/copies', \App\Http\Controllers\BillCopiesController::class)->name('copies');
        Route::get('/bills/{invoice}', [NonGstController::class, 'showInvoice'])->whereNumber('invoice')->name('invoice');
        Route::get('/bills/{invoice}/print', [QuickBillingController::class, 'print'])->whereNumber('invoice')->name('invoice.print');
        Route::post('/bills/{invoice}/cancel', [NonGstController::class, 'cancelInvoice'])->whereNumber('invoice')->name('invoice.cancel');
        Route::get('/customers/{customer}', [NonGstController::class, 'customer'])->name('customer');
        Route::post('/customers/{customer}/receipts', [NonGstController::class, 'storeReceipt'])->name('receipts.store');
        Route::delete('/receipts/{receipt}', [NonGstController::class, 'destroyReceipt'])->name('receipts.destroy');
        Route::get('/password', [NonGstController::class, 'showPassword'])->name('password');

        // Bill generator: silver GST bills from amounts received (UPI / cash) for missed billing
        Route::get('/bill-generator', [BillGeneratorController::class, 'index'])->name('generator.index');
        Route::post('/bill-generator', [BillGeneratorController::class, 'store'])->name('generator.store');
        Route::get('/bill-generator/done', [BillGeneratorController::class, 'done'])->name('generator.done');
        Route::get('/bill-generator/print', [BillGeneratorController::class, 'printAll'])->name('generator.print');

        // Bullion desk with both books (GST + non-GST)
        // Purchases: GST and non-GST purchase bills together
        Route::get('/purchases', [PurchaseSupplierController::class, 'index'])->name('purchases.index');
        Route::post('/purchase-invoices', [PurchaseSupplierController::class, 'storePurchaseInvoice'])->name('purchases.store');
        Route::delete('/purchase-invoices/{purchaseInvoice}', [PurchaseSupplierController::class, 'destroyPurchaseInvoice'])->name('purchases.destroy');
        Route::post('/supplier-payments', [PurchaseSupplierController::class, 'paySupplier'])->name('suppliers.pay');
        Route::post('/suppliers', [PurchaseSupplierController::class, 'storeSupplier'])->name('suppliers.store');

        Route::get('/bullion', [BullionController::class, 'index'])->name('bullion.index');
        Route::post('/bullion', [BullionController::class, 'store'])->name('bullion.store');
        Route::post('/bullion/opening', [BullionController::class, 'storeOpening'])->name('bullion.opening');
        Route::get('/bullion/party/{customer}', [BullionController::class, 'party'])->name('bullion.party');
        Route::post('/bullion/party', [BullionController::class, 'storeParty'])->name('bullion.party.store');
        Route::get('/bullion/print/{entry}', [BullionController::class, 'printEntry'])->name('bullion.print');
        Route::delete('/bullion/{entry}', [BullionController::class, 'destroy'])->name('bullion.destroy');
        Route::delete('/bullion/party/{customer}', [BullionController::class, 'destroyParty'])->name('bullion.party.destroy');
        Route::get('/bullion/exchange/{voucher}/edit', [BullionController::class, 'editExchange'])->name('bullion.exchange.edit');
        Route::put('/bullion/exchange/{voucher}', [BullionController::class, 'updateExchange'])->name('bullion.exchange.update');

        // Custom design orders: photos, advances (thermal estimate), bill GST or non-GST at delivery
        Route::get('/orders', [CustomOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/new', [CustomOrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [CustomOrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/{order}', [CustomOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::get('/orders/{order}/edit', [CustomOrderController::class, 'edit'])->whereNumber('order')->name('orders.edit');
        Route::put('/orders/{order}', [CustomOrderController::class, 'update'])->whereNumber('order')->name('orders.update');
        Route::post('/orders/{order}/pay', [CustomOrderController::class, 'pay'])->whereNumber('order')->name('orders.pay');
        Route::get('/orders/{order}/payments/{payment}/edit', [CustomOrderController::class, 'editPayment'])->whereNumber(['order', 'payment'])->name('orders.payments.edit');
        Route::put('/orders/{order}/payments/{payment}', [CustomOrderController::class, 'updatePayment'])->whereNumber(['order', 'payment'])->name('orders.payments.update');
        Route::delete('/orders/{order}/payments/{payment}', [CustomOrderController::class, 'destroyPayment'])->whereNumber(['order', 'payment'])->name('orders.payments.destroy');
        Route::post('/orders/{order}/status', [CustomOrderController::class, 'status'])->whereNumber('order')->name('orders.status');
        Route::post('/orders/{order}/fix-rate', [CustomOrderController::class, 'fixRate'])->whereNumber('order')->name('orders.fixrate');
        Route::post('/orders/{order}/photos', [CustomOrderController::class, 'addPhotos'])->whereNumber('order')->name('orders.photos');
        Route::get('/orders/{order}/photo/{index}', [CustomOrderController::class, 'photo'])->whereNumber(['order', 'index'])->name('orders.photo');
        Route::get('/orders/{order}/receipt', [CustomOrderController::class, 'receipt'])->whereNumber('order')->name('orders.receipt');
        Route::post('/orders/{order}/deliver', [CustomOrderController::class, 'deliver'])->whereNumber('order')->name('orders.deliver');
        Route::get('/orders/{order}/final-print', [CustomOrderController::class, 'finalPrint'])->whereNumber('order')->name('orders.finalprint');
        Route::delete('/orders/{order}', [CustomOrderController::class, 'destroy'])->whereNumber('order')->name('orders.destroy');
        Route::get('/orders/karigars', [CustomOrderController::class, 'karigars'])->name('orders.karigars');
        Route::get('/orders/karigars/print', [CustomOrderController::class, 'karigarsPrint'])->name('orders.karigars.print');
        Route::get('/orders/karigars/{karigar}/ledger', [CustomOrderController::class, 'karigarLedger'])->whereNumber('karigar')->name('orders.karigars.ledger');
        Route::post('/orders/karigars', [CustomOrderController::class, 'storeKarigar'])->name('orders.karigars.store');
        Route::put('/orders/karigars/{karigar}', [CustomOrderController::class, 'updateKarigar'])->whereNumber('karigar')->name('orders.karigars.update');
        Route::post('/orders/{order}/assign', [CustomOrderController::class, 'assign'])->whereNumber('order')->name('orders.assign');
        Route::get('/orders/{order}/karigar-slip', [CustomOrderController::class, 'jobSlip'])->whereNumber('order')->name('orders.jobslip');
        Route::post('/orders/{order}/hallmark', [CustomOrderController::class, 'sendToHallmark'])->whereNumber('order')->name('orders.hallmark');
        Route::post('/orders/{order}/hallmark/back', [CustomOrderController::class, 'hallmarkBack'])->whereNumber('order')->name('orders.hallmark.back');
        Route::get('/orders/{order}/hallmark-slip', [CustomOrderController::class, 'hallmarkSlip'])->whereNumber('order')->name('orders.hallmarkslip');
        Route::get('/orders/{order}/whatsapp-ready', [CustomOrderController::class, 'whatsappReady'])->whereNumber('order')->name('orders.whatsapp.ready');
        Route::get('/orders/{order}/whatsapp-karigar', [CustomOrderController::class, 'whatsappKarigar'])->whereNumber('order')->name('orders.whatsapp.karigar');
        Route::get('/orders/{order}/whatsapp-thanks', [CustomOrderController::class, 'whatsappThanks'])->whereNumber('order')->name('orders.whatsapp.thanks');
        Route::post('/orders/{order}/metal', [CustomOrderController::class, 'metal'])->whereNumber('order')->name('orders.metal');
        Route::post('/orders/{order}/samples', [CustomOrderController::class, 'giveSample'])->whereNumber('order')->name('orders.samples.store');
        Route::post('/orders/{order}/samples/{sample}/return', [CustomOrderController::class, 'returnSample'])->whereNumber(['order', 'sample'])->name('orders.samples.return');
        Route::delete('/orders/{order}/samples/{sample}', [CustomOrderController::class, 'destroySample'])->whereNumber(['order', 'sample'])->name('orders.samples.destroy');
        Route::get('/orders/{order}/metal/{move}', [CustomOrderController::class, 'voucher'])->whereNumber(['order', 'move'])->name('orders.voucher');
        Route::delete('/orders/{order}/metal/{move}', [CustomOrderController::class, 'destroyMove'])->whereNumber(['order', 'move'])->name('orders.metal.destroy');

        // Backup & delete of the non-GST book
        Route::get('/data', [NonGstDataController::class, 'index'])->name('data');
        Route::post('/data/backup/{what}', [NonGstDataController::class, 'download'])->whereIn('what', ['bills', 'bullion'])->name('data.backup');
        Route::post('/data/restore', [NonGstDataController::class, 'restore'])->name('data.restore');
        Route::post('/data/restore/{name}', [NonGstDataController::class, 'restoreSaved'])->name('data.restore.saved');
        Route::get('/data/file/{name}', [NonGstDataController::class, 'file'])->name('data.file');
        Route::post('/data/delete/{what}', [NonGstDataController::class, 'destroy'])->whereIn('what', ['bills', 'bullion'])->name('data.delete');
        Route::post('/password', [NonGstController::class, 'updatePassword'])->name('password.update');
    });
});
