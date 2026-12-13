<?php

namespace App\Services\Logic;

final class MenuTree
{
	public static function flatten(&$sequence, $tree, $children = "son", $order = true, $parent = null)
	{
		$imparr = [];
		foreach (is_array($tree) ? $tree : [] as $node) {
			if (!is_array($node) || !isset($node["id"])) {
				continue;
			}
			$sequence++;
			if ($parent !== null) {
				$node["pid"] = $parent;
			}
			if ($order) {
				$node["order"] = $sequence;
			}
			$descendants = $node[$children] ?? null;
			unset($node[$children]);
			$imparr[] = $node;
			if (is_array($descendants)) {
				$imparr = array_merge($imparr, self::flatten($sequence, $descendants, $children, $order, $node["id"]));
			}
		}
		return $imparr;
	}
	public static function build($data, $son = "son")
	{
		if (empty($data)) {
			return [];
		}
		$_data = array_column($data, null, "id");
		$result = [];
		foreach ($_data as $key => $val) {
			$parent = $val["pid"] ?? 0;
			if ($parent && $parent != $key && isset($_data[$parent])) {
				$_data[$parent][$son][] =& $_data[$key];
			} else {
				$result[] =& $_data[$key];
			}
		}
		return $result;
	}
}
