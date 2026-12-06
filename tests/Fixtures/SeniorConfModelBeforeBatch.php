<?php

namespace Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SeniorConfModelBeforeBatch extends Model
{
    protected $table = 'senior_conf';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function getProductUseConfLinksList($product_id)
    {
        return $this->getProductUseConfLinksMap($this->getVisibleConfigurationIds($product_id));
    }

    public function getProductUseConfLinksMap($config_id)
    {
        $query = DB::table('product_config_options_links')
            ->whereIn('config_id', $this->configurationIds($config_id))->where('type', 'condition')->where('relation_id', 0);
        $res_data = $this->readLinks($query);
        foreach ($res_data as &$res) {
            $res['result'] = $this->readLinks(DB::table('product_config_options_links')
                ->where('relation_id', $res['id'])->where('type', 'result'));
        }

        return $res_data;
    }

    public function getProductUseConfLinksListExchange($product_id)
    {
        return $this->getProductUseConfLinksMapExchange($this->getVisibleConfigurationIds($product_id));
    }

    public function getProductUseConfLinksMapExchange($config_id)
    {
        $query = DB::table('product_config_options_links')
            ->whereIn('config_id', $this->configurationIds($config_id))->where('type', 'result');
        $res_data = $this->readLinks($query, includeRelationId: true);
        foreach ($res_data as &$res) {
            $res['result'] = $this->readLinks(DB::table('product_config_options_links')
                ->where('id', $res['relation_id'])->where('type', 'condition'));
        }

        return $res_data;
    }

    public function getProductConfOne($config_id)
    {
        $row = DB::table('product_config_options')->where('id', $config_id)->first();

        return $row === null ? null : (array) $row;
    }

    public function getProductUseConfSubNames($sub_ids)
    {
        return DB::table('product_config_options_sub')->whereIn('id', $this->configurationIds($sub_ids))->pluck('option_name')->all();
    }

    private function getVisibleConfigurationIds($productId): array
    {
        return DB::table('product_config_options as pco')->leftJoin('product_config_links as pcl', 'pcl.gid', '=', 'pco.gid')
            ->where('pcl.pid', $productId)->where('pco.hidden', 0)->pluck('pco.id')->all();
    }

    private function configurationIds($ids): array
    {
        return is_array($ids) ? $ids : (($ids === null || $ids === '') ? [] : explode(',', (string) $ids));
    }

    private function readLinks(Builder $query, bool $includeRelationId = false): array
    {
        $columns = ['id', 'config_id', 'relation', 'sub_id'];
        if ($includeRelationId) {
            $columns[] = 'relation_id';
        }

        return $query->get($columns)->map(static function ($row) {
            $row = (array) $row;
            $row['sub_id'] = json_decode((string) $row['sub_id'], true);

            return $row;
        })->all();
    }
}
