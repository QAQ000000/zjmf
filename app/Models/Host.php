<?php

namespace App\Models;

use App\Services\Logic\HostUpstreamBinding;
use App\Services\Servers\ServerAccessHash;
use App\Services\Servers\ServerPassword;
use App\Support\ClientRequestRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Host extends Model
{
    protected $table = 'host';
    protected $guarded = ['id'];
    public $timestamps = false;

	public function getProvisionParams($hostid = 0)
	{
		$query = DB::table("host as a")
			->leftJoin("products as b", "a.productid", "=", "b.id")
			->leftJoin("servers as c", "a.serverid", "=", "c.id")
			->where("a.id", $hostid)
			->select([
				"a.id as hostid", "a.productid", "a.uid", "a.serverid", "a.regdate", "a.domain", "a.payment", "a.amount",
				"a.billingcycle", "a.nextduedate", "a.nextinvoicedate", "a.termination_date", "a.domainstatus", "a.username",
				"a.password as host_password", "a.notes", "a.promoid", "a.suspendreason", "a.overideautosuspend",
				"a.overidesuspenduntil", "a.dedicatedip", "a.assignedips", "a.dcimid", "a.dcim_os", "a.os", "b.gid", "b.name",
				"b.description", "b.hidden", "b.show_domain_options", "b.welcome_email", "b.stock_control", "b.qty", "b.pay_type",
				"b.allow_qty", "b.auto_setup", "b.config_option2", "b.config_option3", "b.config_option4", "b.config_option5",
				"b.config_option6", "b.config_option7", "b.config_option8", "b.config_option9", "b.config_option10",
				"b.config_option11", "b.config_option12", "b.config_option13", "b.config_option14", "b.config_option15",
				"b.config_option16", "b.config_option17", "b.config_option18", "b.config_option19", "b.config_option20",
				"b.config_option21", "b.config_option22", "b.config_option23", "b.config_option24", "b.config_options_upgrade",
				"b.retired", "b.is_featured", "b.location_version", "b.upstream_price_type", "b.upstream_price_value",
				"c.ip_address as server_ip", "c.hostname as server_host", "c.username as server_username", "c.password as server_password",
				"c.accesshash", "c.secure", "c.port", "c.type as module_type",
			]);
		$data = (array) HostUpstreamBinding::project($query, 'a', 'b', [
			'type', 'server_group', 'config_option1', 'api_type', 'upstream_version', 'zjmf_api_id', 'upstream_pid',
		])->first();
		if (empty($data)) {
			return [];
		}
		if ($data["secure"] == 1) {
			$data["server_http_prefix"] = "https";
		} else {
			$data["server_http_prefix"] = "http";
		}
		$data["accesshash"] = ServerAccessHash::decode($data["accesshash"]);
		$data["server_password"] = ServerPassword::decode($data["server_password"]);
		$data["password"] = cmf_decrypt($data["host_password"]);
		$data["user_info"] = ClientRequestRecord::read((int) $data["uid"]);
		$customfields = (new Customfield())->getCustomValue($data["productid"], $hostid, "product");
		$data["customfields"] = [];
		foreach ($customfields as $k => $v) {
			$data["customfields"][$v["fieldname"]] = $v["value"];
		}
		return $data + $this->getProvisionConfigOption($hostid);
	}
	public function getProvisionConfigOption($hostid = 0)
	{
		$config_options = DB::table("host_config_options as a")
			->leftJoin("product_config_options as b", "a.configid", "=", "b.id")
			->leftJoin("product_config_options_sub as c", function ($join) {
				$join->on("a.configid", "=", "c.config_id")->on("a.optionid", "=", "c.id")->where("b.option_type", "!=", 4);
			})
			->where("a.relid", $hostid)->get(["a.qty", "b.option_name", "b.option_type", "c.option_name as sub_option", "b.upgrade"]);
		$data["configoptions"] = [];
		$data["configoptions_upgrade"] = [];
		foreach ($config_options as $option) {
			$key = explode("|", (string) $option->option_name, 2)[0];
			$value = $option->qty;
			if (!judgeQuantity($option->option_type)) {
				$value = $option->sub_option === null ? null : explode("|", $option->sub_option, 2)[0];
			}
			if ($option->upgrade == 1) {
				$data["configoptions_upgrade"][$key] = $value;
			}
			$data["configoptions"][$key] = $value;
		}
		return $data;
	}
	public function getConfigOption($host, $key)
	{
		if (empty($key)) {
			return [];
		}
		$res = (array) DB::table("host_config_options as a")
			->leftJoin("product_config_options as b", "a.configid", "=", "b.id")
			->leftJoin("product_config_options_sub as c", function ($join) {
				$join->on("a.configid", "=", "c.config_id")->on("a.optionid", "=", "c.id");
			})
			->where("a.relid", $host)->where("b.option_name", "like", $key . "|%")
			->first(["a.id", "a.qty", "a.configid", "a.optionid", "b.option_name", "b.option_type", "b.upgrade", "c.option_name as sub_option"]);
		if (empty($res)) {
			return [];
		}
		$res["sub_option_arr"] = explode("|", (string) $res["sub_option"]);
		return $res;
	}
	public function isZjmfApi($host_id)
	{
		$query = DB::table("host as a")->leftJoin("products as b", "a.productid", "=", "b.id")->where("a.id", $host_id);
		$host = HostUpstreamBinding::project($query, 'a', 'b', ['api_type'])->first();
		return in_array($host->api_type ?? null, ["zjmf_api", "resource"], true);
	}
}
