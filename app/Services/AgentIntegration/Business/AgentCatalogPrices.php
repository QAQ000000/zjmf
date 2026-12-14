<?php

namespace App\Services\AgentIntegration\Business;

use App\Services\Logic\ProductEditWriter;
use App\Services\Pricing\CustomerPriceMultiplier;
use App\Services\Pricing\PricePercentageAllocation;
use App\Services\Pricing\ProductBasePrice;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AgentCatalogPrices
{
    public function __construct(private readonly ProductEditWriter $writer) {}

    public static function inputDefinition(): array
    {
        $money = '(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?';

        return ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => ToolDefinition::object([
            'currency_id' => ToolDefinition::id(),
            'cycle' => ['type' => 'string', 'enum' => array_keys(config('price_type'))],
            'amount' => ['type' => 'string', 'pattern' => '^(?:'.$money.'|-1(?:\.00?)?)$'],
            'setup_fee' => ['type' => 'string', 'pattern' => '^'.$money.'$'],
        ], ['currency_id', 'cycle']) + ['minProperties' => 3]];
    }

    public static function managedExternally(array $product): bool
    {
        return !in_array($product['api_type'], ['', 'normal', 'manual'], true)
            || (int) $product['upstream_pid'] > 0 || (int) $product['zjmf_api_id'] > 0
            || (int) $product['upper_reaches_id'] > 0 || (int) $product['resource_pid'] > 0;
    }

    public function read(array $product): array
    {
        $stored = $this->rows((int) $product['id'])->get()->keyBy('currency');
        $percent = CustomerPriceMultiplier::forCatalogue($product);
        $cycles = config('price_type');
        $result = [];
        foreach (DB::table('currencies')->orderBy('id')->get(['id', 'code']) as $currency) {
            $row = (array) $stored->get($currency->id);
            $prices = [];
            foreach ($cycles as $cycle => $columns) {
                $available = ProductBasePrice::configured($row, $cycle, requireSetup: false);
                $base = ProductBasePrice::fromColumns($row, $columns);
                $part = ['cycle' => $available ? $base['cycle'] : 0, 'setup' => $base['setup'], 'eligible' => true];
                [$payable] = PricePercentageAllocation::apply([$part], $percent);
                $prices[] = ['cycle' => $cycle, 'amount' => $available ? $payable['cycle'] : '-1.00',
                    'setup_fee' => $payable['setup']];
            }
            $result[] = ['currency_id' => (int) $currency->id, 'currency' => $currency->code, 'cycles' => $prices];
        }

        return $result;
    }

    public function save(array $product, array $updates): void
    {
        if (self::managedExternally($product)) {
            throw new ToolFailure('forbidden', '代理商品价格仅供查询。');
        }

        $currencies = DB::table('currencies')->whereIn('id', array_column($updates, 'currency_id'))->pluck('id')->flip();
        $cycles = config('price_type');
        $seen = [];
        $prices = [];
        foreach ($updates as $change) {
            $id = $change['currency_id'];
            $cycle = $change['cycle'];
            if (!$currencies->has($id)) {
                throw ValidationException::withMessages(['prices' => '币种不存在。']);
            }
            if (isset($seen[$id][$cycle]) || !isset($cycles[$cycle])) {
                throw ValidationException::withMessages(['prices' => '币种及计费周期必须有效且唯一。']);
            }
            $seen[$id][$cycle] = true;
            [$amount, $setup] = $cycles[$cycle];
            foreach (['amount' => $amount, 'setup_fee' => $setup] as $field => $column) {
                if (isset($change[$field])) {
                    $prices[$id][$column] = $change[$field];
                }
            }
        }

        $id = (int) $product['id'];
        $existing = $this->rows($id)->whereIn('currency', array_keys($prices))->lockForUpdate()->get(['id', 'currency'])->keyBy('currency');
        foreach ($prices as $currencyId => $patch) {
            $row = $existing->get($currencyId);
            if ($row !== null) {
                DB::table('pricing')->where('id', $row->id)->update($patch);
                unset($prices[$currencyId]);
            }
        }
        $this->writer->savePrices($id, $prices);
    }

    private function rows(int $id): Builder
    {
        return DB::table('pricing')->where('type', 'product')->where('relid', $id)->orderByDesc('id');
    }
}
