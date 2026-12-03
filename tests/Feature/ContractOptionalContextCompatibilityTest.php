<?php

namespace Tests\Feature;

use App\Services\Logic\Contract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ContractOptionalContextCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('configuration', static function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('host', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('productid');
            $table->unsignedInteger('uid');
            $table->string('domainstatus');
        });
        Schema::create('contract', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedTinyInteger('status')->default(1);
            $table->string('product_id');
            $table->unsignedTinyInteger('base')->default(0);
            $table->unsignedTinyInteger('force')->default(0);
        });
        Schema::create('contract_pdf', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('pdf_num')->default('');
            foreach (['contract_id', 'uid', 'host_id', 'status', 'create_time'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
            foreach (['pdf_address', 'information', 'ip', 'remark'] as $column) {
                $table->string($column)->default('');
            }
        });
        DB::table('contract')->insert(['id' => 27, 'product_id' => '5', 'force' => 1]);
    }

    public static function hostStates(): array
    {
        return [
            'missing host' => [null, false],
            'pending host' => ['Pending', false],
            'cancelled host' => ['Cancelled', false],
            'deleted host' => ['Deleted', false],
            'active host' => ['Active', true],
            'suspended host' => ['Suspended', true],
        ];
    }

    #[DataProvider('hostStates')]
    public function test_only_eligible_existing_hosts_return_a_contract(?string $state, bool $eligible): void
    {
        if ($state !== null) {
            DB::table('host')->insert(['id' => 3, 'productid' => 5, 'uid' => 7, 'domainstatus' => $state]);
        }

        $contract = (new Contract())->getHostContract(3);
        if ($eligible) {
            $this->assertSame(27, (int) $contract['id']);
            $this->assertSame(1, (int) $contract['force']);
        } else {
            $this->assertSame([], $contract);
        }
        $this->assertSame(0, DB::table('contract_pdf')->count());
    }

    public function test_contract_creation_without_a_user_agent_keeps_an_empty_string(): void
    {
        $previous = $_SERVER['HTTP_USER_AGENT'] ?? null;
        unset($_SERVER['HTTP_USER_AGENT']);
        try {
            $id = (new Contract())->createContract(27, 0, 7);
            $this->assertIsInt($id);
            $this->assertDatabaseHas('contract_pdf', [
                'id' => $id, 'contract_id' => 27, 'host_id' => 0, 'uid' => 7, 'status' => 2, 'information' => '',
            ]);
        } finally {
            if ($previous !== null) {
                $_SERVER['HTTP_USER_AGENT'] = $previous;
            }
        }
    }

    public function test_contract_creation_preserves_a_present_user_agent(): void
    {
        $previous = $_SERVER['HTTP_USER_AGENT'] ?? null;
        $_SERVER['HTTP_USER_AGENT'] = 'Contract regression client';
        try {
            $id = (new Contract())->createContract(27, 0, 7);
            $this->assertDatabaseHas('contract_pdf', ['id' => $id, 'information' => 'Contract regression client']);
        } finally {
            if ($previous === null) {
                unset($_SERVER['HTTP_USER_AGENT']);
            } else {
                $_SERVER['HTTP_USER_AGENT'] = $previous;
            }
        }
    }
}
