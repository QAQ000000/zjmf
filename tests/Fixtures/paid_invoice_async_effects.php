<?php

use App\Http\Controllers\Admin\PublicController;
use App\Jobs\InvoicePaidJob;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\Email;
use App\Services\Logic\Host;
use App\Services\Logic\PaidInvoiceDispatches;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\AsyncPipeline;

(require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
(require database_path('migrations/2026_12_02_000004_create_paid_invoice_effects_table.php'))->up();
Schema::table('clients', static fn (Blueprint $table) => $table->decimal('credit')->default('10.00'));
Schema::create('credit', static function (Blueprint $table): void {
    foreach (['uid', 'relid', 'create_time', 'aff_refund'] as $field) {
        $table->integer($field);
    }
    foreach (['description', 'notes', 'amount', 'balance'] as $field) {
        $table->string($field);
    }
});
Schema::create('invoices', static function (Blueprint $table): void {
    $table->id();
    foreach (['uid', 'paid_time', 'delete_time', 'is_delete'] as $field) {
        $table->integer($field)->default(0);
    }
    foreach (['status', 'type', 'notes', 'invoice_num'] as $field) {
        $table->string($field)->default('');
    }
});
Schema::create('invoice_items', static function (Blueprint $table): void {
    $table->id();
    foreach (['invoice_id', 'uid', 'rel_id', 'delete_time'] as $field) {
        $table->integer($field)->default(0);
    }
    $table->string('type');
    $table->decimal('amount')->default(0);
});
Schema::create('dcim_buy_record', static fn (Blueprint $table) => $table->integer('invoiceid'));
Schema::create('user', static function (Blueprint $table): void {
    $table->id();
    $table->boolean('is_receive')->default(false);
});
Schema::create('products', static function (Blueprint $table): void {
    $table->id();
    foreach (['welcome_email', 'type', 'pay_type', 'api_type', 'auto_setup'] as $field) {
        $table->string($field)->default('');
    }
});
Schema::create('host', static function (Blueprint $table): void {
    $table->id();
    foreach (['uid', 'orderid', 'productid', 'regdate', 'nextduedate', 'nextinvoicedate'] as $field) {
        $table->integer($field)->default(0);
    }
    $table->string('domainstatus')->default('Pending');
    $table->string('billingcycle')->default('onetime');
});
Schema::create('orders', static function (Blueprint $table): void {
    $table->id();
    $table->decimal('amount')->default(0);
});

DB::table('products')->insert(['id' => 11, 'auto_setup' => 'payment']);
DB::table('orders')->insert(['id' => 61, 'amount' => '25.00']);
DB::table('host')->insert(['id' => 51, 'uid' => 7, 'orderid' => 61, 'productid' => 11]);
DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'type' => 'product', 'status' => 'Paid', 'paid_time' => 123]);
DB::table('invoice_items')->insert([
    ['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'type' => 'host', 'rel_id' => 51, 'amount' => '25.00'],
    ['id' => 2, 'invoice_id' => 71, 'uid' => 7, 'type' => 'recharge', 'rel_id' => 0, 'amount' => '5.25'],
]);

$calls = ['default' => 0, 'client' => 0, 'create' => 0];
$mail = Mockery::mock(Email::class);
$mail->shouldReceive('sendEmailBaseFinal')->andReturnUsing(static function ($id, $name) use (&$calls, $mode) {
    $recipient = $name === '付款成功提醒' ? 'client' : 'default';
    $attempt = ++$calls[$recipient];
    return ['status' => $mode === 'billing_partial' && $recipient === 'client' && $attempt === 1 ? 'error' : 'success'];
});
$app->instance(Email::class, $mail);
$app->instance(ClientNotifications::class, Mockery::mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false)->getMock());
$app->instance(Host::class, Mockery::mock(Host::class)->shouldReceive('createFinal')->andReturnUsing(static function () use (&$calls, $mode) {
    $attempt = ++$calls['create'];
    if ($mode === 'billing_retryable_create' && $attempt === 1) {
        return \App\Services\Logic\DcimCreationAllocation::waitingForDetails();
    }
    if ($mode === 'billing_uncertain_create') {
        throw new RuntimeException('Synthetic uncertain provisioning outcome');
    }
    DB::table('host')->where('id', 51)->update(['domainstatus' => 'Active']);
    return ['status' => 200, 'msg' => 'created'];
})->getMock());

AsyncPipeline::$receiver = static function ($options) use ($controller, $mode) {
    $first = count(AsyncPipeline::$requests) === 1;
    AsyncPipeline::$transportError = 0;
    AsyncPipeline::$httpCode = 200;
    if ($first && $mode === 'billing_timeout') {
        AsyncPipeline::$transportError = CURLE_OPERATION_TIMEDOUT;
        AsyncPipeline::$httpCode = 100;
        return false;
    }
    AsyncPipeline::$input = $options[CURLOPT_POSTFIELDS];
    $response = $controller->asyncCurlMulti()->getContent();
    if ($first && $mode === 'billing_lost_reply') {
        AsyncPipeline::$transportError = CURLE_OPERATION_TIMEDOUT;
        AsyncPipeline::$httpCode = 100;
        return false;
    }
    return $response;
};

$dispatchId = app(PaidInvoiceDispatches::class)->record(71, true, true);
DB::table('paid_invoice_dispatches')->where('id', $dispatchId)->update(['dispatch_token' => 'fixture']);
$job = new InvoicePaidJob(['dispatch_id' => $dispatchId, 'dispatch_token' => 'fixture']);
$observe = static function () use ($dispatchId): array {
    $effects = DB::table('paid_invoice_effects')->where('dispatch_id', $dispatchId)->where('item_id', 1)
        ->whereIn('action', ['mail:default', 'mail:client', 'create']);
    return [
        'dispatch' => DB::table('paid_invoice_dispatches')->where('id', $dispatchId)->value('status'),
        'states' => (clone $effects)->pluck('status', 'action')->all(),
        'error' => $effects->where('action', 'mail:default')->value('last_error'),
    ];
};
foreach (['after_first', 'after_retry'] as $attempt) {
    try {
        $job->handle();
    } catch (RuntimeException $e) {
        if (!str_starts_with($e->getMessage(), 'Invoice 71 incomplete')) {
            throw $e;
        }
    }
    AsyncPipeline::$result[$attempt] = $observe();
}
AsyncPipeline::$result['calls'] = $calls;
AsyncPipeline::$result['ledger_rows'] = DB::table('credit')->count();
AsyncPipeline::$result['balance'] = DB::table('clients')->where('id', 7)->value('credit');
