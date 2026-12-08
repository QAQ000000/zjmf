<?php

namespace App\Services\Admin\Reports;

use App\Support\ThinkDbBridge;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class NewClientStatistics
{
    public function read(array $params): array
    {
        $year = !empty($params['year']) ? $params['year'] : date('Y');
        $month = !empty($params['month']) ? $params['month'] : date('m');
        $days = date('t', strtotime($year.'-'.$month.'-01'));
        $windows = $dayWindows = [];
        for ($day = 1; $day <= $days; $day++) {
            $start = (int) strtotime($year.'-'.$month.'-'.$day);
            $end = (int) strtotime($year.'-'.$month.'-'.$day.' 23:59:59');
            $key = $start.':'.$end;
            $windows[$key] ??= ['start' => $start, 'end' => $end, 'bucket' => count($windows)];
            $dayWindows[$day] = $windows[$key]['bucket'];
        }
        $years = $this->years();
        $clients = $this->daily(DB::table('clients')->where('status', 1), 'create_time', $windows)
            ->selectRaw('COUNT(*) AS total')->get()->keyBy('bucket');
        // A completed order historically means an invoice in Active status, not Paid.
        $orders = $this->daily(DB::table('orders as o')->leftJoin('invoices as nv', 'nv.id', '=', 'o.invoiceid')
            ->where('o.delete_time', 0), 'o.create_time', $windows)
            ->selectRaw('COUNT(*) AS total')->selectRaw('SUM(CASE WHEN '.$this->column('nv.status').' = ? THEN 1 ELSE 0 END) AS completed', ['Active'])
            ->get()->keyBy('bucket');
        // Reply count is the count of tickets created that day whose status is not 1.
        $tickets = $this->daily(DB::table('ticket'), 'create_time', $windows)
            ->selectRaw('COUNT(*) AS total')->selectRaw('SUM(CASE WHEN '.$this->column('status').' <> ? THEN 1 ELSE 0 END) AS replied', [1])
            ->get()->keyBy('bucket');
        $cancellations = $this->daily(DB::table('cancel_requests'), 'create_time', $windows)
            ->selectRaw('COUNT(*) AS total')->get()->keyBy('bucket');
        $data = [];
        foreach ($dayWindows as $day => $bucket) {
            $data[] = [
                'day_string' => $month.'月'.$day.'日',
                'new_clients_count' => (int) ($clients[$bucket]->total ?? 0),
                'new_order_count' => (int) ($orders[$bucket]->total ?? 0),
                'complete_order_count' => (int) ($orders[$bucket]->completed ?? 0),
                'new_ticket_count' => (int) ($tickets[$bucket]->total ?? 0),
                'reply_ticket_count' => (int) ($tickets[$bucket]->replied ?? 0),
                'cancel_requests_count' => (int) ($cancellations[$bucket]->total ?? 0),
            ];
        }

        return ['client_data' => $data, 'new_client_years_group' => $years];
    }

    private function daily(Builder $query, string $column, array $windows): Builder
    {
        // Match PHP's original inclusive daily ranges even when MySQL uses another timezone.
        $case = 'CASE';
        $bindings = [];
        foreach ($windows as $window) {
            $case .= ' WHEN '.$this->column($column).' BETWEEN ? AND ? THEN '.$window['bucket'];
            array_push($bindings, $window['start'], $window['end']);
        }

        return $query->whereBetween($column, [min(array_column($windows, 'start')), max(array_column($windows, 'end'))])
            ->selectRaw($case.' END AS bucket', $bindings)->groupBy('bucket');
    }

    private function column(string $column): string
    {
        return DB::connection()->getQueryGrammar()->wrap($column);
    }

    private function years(): array
    {
        $year = ThinkDbBridge::name('clients')->where('status', 1)->order('create_time asc')
            ->fieldRaw("FROM_UNIXTIME(create_time,'%Y') as year")->value('year');
        $years = [];
        $nowYear = date('Y');
        if (!$year) {
            return [['label' => $nowYear.'年', 'value' => $nowYear]];
        }
        for ($index = $year; $index <= $nowYear; $index++) {
            $years[] = ['label' => $index.'年', 'value' => $index];
        }

        return $years;
    }
}
