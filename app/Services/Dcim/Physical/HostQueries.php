<?php

namespace App\Services\Dcim\Physical;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Builder;
use App\Services\Logic\HostUpstreamBinding;

final class HostQueries
{
    public function __construct(private readonly DcimContext $context) {}

	public function physicalHostQuery(
		$id,
		array $columns,
		array $drivers,
		array $bindingFields = ["config_option1", "api_type", "zjmf_api_id"],
	): Builder {
		$query = DB::table("host as a")
			->leftJoin("products as b", "a.productid", "=", "b.id")
			->where("a.id", $id)
			->select($columns);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", $bindingFields);
		HostUpstreamBinding::where($query, "a", "b", "api_type", $drivers);

		return $query;
	}
	public function whmcsHostId($hostId, $productId): mixed
	{
		return DB::table("customfieldsvalues as a")
			->leftJoin("customfields as b", "a.fieldid", "=", "b.id")
			->where("a.relid", $hostId)
			->where("b.type", "product")
			->where("b.relid", $productId)
			->where("b.fieldname", "hostid")
			->value("a.value");
	}
}
