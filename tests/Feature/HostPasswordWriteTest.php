<?php

namespace Tests\Feature;

use App\Services\Cart\CheckoutOrderWriter;
use App\Services\Orders\AdminOrderWriter;
use App\Support\Credentials\CredentialCipher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HostPasswordWriteTest extends TestCase
{
    use ProductEditDatabase;

    public function test_checkout_persists_randomized_host_ciphertext_and_keeps_an_empty_password_empty(): void
    {
        $this->createProductEditTables(['activity_log', 'admin_log', 'configuration', 'host', 'invoices', 'orders', 'products']);
        Queue::fake();
        DB::table('products')->insert(['id' => 17, 'type' => 'other', 'api_type' => 'normal']);
        $writer = new CheckoutOrderWriter;
        $plain = 'Fixture<&密码2026';
        $first = $this->writeHost($writer, $plain, 2);
        $sibling = DB::table('host')->orderByDesc('id')->value('password');
        $this->assertNotSame($first, $sibling);
        $this->assertSame($plain, cmf_decrypt($sibling));
        $second = $this->writeHost($writer, $plain);

        $this->assertTrue(CredentialCipher::isEncrypted($first));
        $this->assertTrue(CredentialCipher::isEncrypted($second));
        $this->assertNotSame($first, $second);
        $this->assertSame($plain, CredentialCipher::decrypt($first, 'host'));
        $this->assertSame($plain, cmf_decrypt($second));
        $this->assertSame('', $this->writeHost($writer, ''));
    }

    public function test_admin_order_writes_generated_host_password_and_preserves_an_empty_rule(): void
    {
        $this->createProductEditTables(['host', 'invoices', 'orders', 'products']);
        Queue::fake();
        DB::table('products')->insert(['id' => 17, 'type' => 'other', 'api_type' => 'normal']);
        $writer = new AdminOrderWriter;
        $order = ['uid' => 7, 'amount' => 0, 'payment' => '', 'status' => 'Pending'];
        $item = ['qty' => 1, 'product_config' => [], 'customfields' => [], 'productid' => 17,
            'uid' => 7, 'billingcycle' => 'monthly'];
        DB::table('products')->where('id', 17)->update(['password' => json_encode(['rule' => ['len_num' => 12]])]);
        $generated = $writer->persist($order, [$item], false, false, null, null, static fn () => null);
        $ciphertext = DB::table('host')->where('id', $generated['hosts'][0]['hid'])->value('password');
        $this->assertTrue(CredentialCipher::isEncrypted($ciphertext));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{12}$/D', CredentialCipher::decrypt($ciphertext, 'host'));

        DB::table('products')->where('id', 17)->update(['password' => '']);
        $empty = $writer->persist($order, [$item], false, false, null, null, static fn () => null);
        $this->assertDatabaseHas('host', ['id' => $empty['hosts'][0]['hid'], 'password' => '']);
    }

    private function writeHost(CheckoutOrderWriter $writer, string $password, int $quantity = 1): string
    {
        $item = [
            'qty' => $quantity, 'product_config' => [], 'customfields' => [], 'host' => 'fixture.example.invalid',
            'password' => $password, 'productid' => 17, 'uid' => 7, 'billingcycle' => 'monthly',
        ];
        $order = $writer->persist(
            uid: 7, total: 0, payment: '', defaultPayment: '', createInvoice: false, productItems: [$item],
            products: [], promo: [], cartData: false, insertCart: false, notes: '', downstream: null,
            logFormats: ['order' => 'fixture order %d', 'invoice' => 'fixture invoice %d'],
            invoiceErrorMessage: 'Fixture invoice failed', stockErrorMessage: static fn ($name) => $name,
        );

        return DB::table('host')->where('id', $order['hosts'][0]['hid'])->value('password');
    }
}
