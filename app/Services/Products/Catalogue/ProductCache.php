<?php

namespace App\Services\Products\Catalogue;

use Illuminate\Support\Facades\Cache;

final class ProductCache
{
    public function __construct(private readonly ProductContext $context) {}

	public function updateDetailCache($pids = [])
	{
		if (!is_array($pids)) {
			$pids = [$pids];
		}
		$products = $pids ? $this->context->product->getProducts($pids) : [];
		foreach ($pids as $pid) {
			$tmp = isset($products[$pid]) ? [$pid => $products[$pid]] : [];
			Cache::forever($this->context->detailKey() . $pid, json_encode($tmp));
			unset($tmp);
		}
		return true;
	}
	public function deleteDetailCache($pids = [])
	{
		if (!is_array($pids)) {
			$pids = [$pids];
		}
		foreach ($pids as $pid) {
			Cache::forget($this->context->detailKey() . $pid);
		}
		return true;
	}
	public function getDetailCache($pid)
	{
		$tmp = Cache::get($this->context->detailKey() . $pid);
		return json_decode($tmp ?? '', true);
	}
	public function updateInfoCache()
	{
		$infos = \App\Support\ThinkDbBridge::name("products")->field("id,name,location_version,stock_control,qty")->select()->toArray();
		Cache::forever($this->context->infoKey(), json_encode($infos));
		unset($infos);
		return true;
	}
	public function getInfoCache()
	{
		$tmp = Cache::get($this->context->infoKey());
		return json_decode($tmp ?? '', true);
	}
	public function deleteInfoCache()
	{
		Cache::forget($this->context->infoKey());
		return true;
	}
	public function updateCache($pids = [])
	{
		if (!is_array($pids)) {
			$pids = [$pids];
		}
		$this->context->product->updateInfoCache();
		$this->context->product->updateDetailCache($pids);
		$this->context->product->updateListCache($pids);
		return true;
	}
	public function updateListCache($pids = [], $force = false)
	{
		if (!is_array($pids)) {
			$pids = [$pids];
		}
		$list = $this->context->product->getListCache();
		if (empty($list) || $force || !$pids) {
			$list = $this->context->product->getList();
		} else {
			$tmp = $this->context->product->getList($pids);
			$list = $tmp + array_diff_key($list, array_fill_keys($pids, true));
		}
		if ($list) {
			Cache::forever($this->context->listKey(), json_encode($list));
		} else {
			Cache::forget($this->context->listKey());
		}
		unset($list);
		unset($tmp);
		return true;
	}
	public function getListCache()
	{
		$list = Cache::get($this->context->listKey());
		return json_decode($list ?? '', true);
	}
	public function deleteListCache()
	{
		Cache::forget($this->context->listKey());
		return true;
	}
}
