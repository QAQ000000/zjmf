<?php

function judgeYesNo($option_type)
{
	if ($option_type == 3) {
		return true;
	}
	return false;
}

function judgeOs($option_type)
{
	if ($option_type == 5) {
		return true;
	}
	return false;
}

function judgeQuantity($option_type)
{
	if ($option_type == 4 || $option_type == 7 || $option_type == 9 || $option_type == 11 || $option_type == 14 || $option_type == 15 || $option_type == 16 || $option_type == 17 || $option_type == 18 || $option_type == 19) {
		return true;
	}
	return false;
}

function judgeQuantityStage($option_type)
{
	if ($option_type == 15 || $option_type == 16 || $option_type == 17 || $option_type == 18 || $option_type == 19) {
		return true;
	}
	return false;
}

function judgeNoc($option_type)
{
	if ($option_type == 12) {
		return true;
	}
	return false;
}

function judgeBw($option_type)
{
	if ($option_type == 10 || $option_type == 11) {
		return true;
	}
	return false;
}

function configoptionsUnit($option_type)
{
	if (judgebw($option_type)) {
		return " Mbps ";
	} else {
		if ($option_type == 4) {
			return " x 1";
		} else {
			return "";
		}
	}
}

function getUnitByOptionType($option_type)
{
	if (!$option_type) {
		return "";
	}
	$unit = config("configurable_option_type_name")[$option_type - 1]["unit"];
	return $unit;
}

function advancedConfigOptionFilter($config_id, $configoptions = [])
{
	$configoptions_filter = [];
	if (empty($configoptions)) {
		return $configoptions_filter;
	}
	$need_option_type = \App\Support\ThinkDbBridge::name("product_config_options")->where("id", $config_id)->value("option_type");
	$need_sub_id = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $config_id)->order("sort_order", "asc")->order("id", "asc")->column("id");
	$need_sub_id_filter = [];
	foreach ($configoptions as $k => $v) {
		$option_type = \App\Support\ThinkDbBridge::name("product_config_options")->where("id", $k)->value("option_type");
		$conditions = \App\Support\ThinkDbBridge::name("product_config_options_links")->where("config_id", $k)->where("type", "condition")->where("relation_id", 0)->withAttr("sub_id", function ($value) {
			return json_decode($value, true);
		})->select()->toArray();
		foreach ($conditions as $kk => $vv) {
			$condition_relation = $vv["relation"];
			$sub_id = $vv["sub_id"];
			$result = \App\Support\ThinkDbBridge::name("product_config_options_links")->where("relation_id", $vv["id"])->where("type", "result")->withAttr("sub_id", function ($value) {
				return json_decode($value, true);
			})->select()->toArray();
			if (judgequantity($option_type)) {
				if (!empty($sub_id)) {
					if ($condition_relation == "seq") {
						foreach ($sub_id as $r => $s) {
							if ($s["qty_minimum"] <= $v && $v <= $s["qty_maximum"]) {
								foreach ($result as $rr => $ss) {
									$result_relation3 = $ss["relation"];
									$result_sub_id3 = $ss["sub_id"];
									if ($ss["config_id"] == $config_id) {
										if ($result_relation3 == "seq") {
											foreach ($result_sub_id3 as $rrr => $sss) {
												foreach ($need_sub_id as $r4 => $s4) {
													if ($rrr == $s4) {
														if (judgequantity($need_option_type)) {
															$need_sub_id_filter[] = $sss["qty_minimum"] > 0 ? $sss["qty_minimum"] : 0;
														} else {
															$need_sub_id_filter[] = $s4;
														}
													}
												}
											}
										} else {
											foreach ($result_sub_id3 as $r5 => $s5) {
												foreach ($need_sub_id as $r6 => $s6) {
													if ($r5 == $s6) {
														unset($need_sub_id[$r6]);
													}
												}
											}
										}
									}
								}
							}
						}
					} else {
						foreach ($sub_id as $r7 => $s7) {
							if ($s7["qty_minimum"] <= $v && $v <= $s7["qty_maximum"]) {
								foreach ($result as $r8 => $s8) {
									$result_relation4 = $s8["relation"];
									$result_sub_id4 = $s8["sub_id"];
									if ($s8["config_id"] == $config_id) {
										if ($result_relation4 == "seq") {
											foreach ($result_sub_id4 as $r9 => $s9) {
												foreach ($need_sub_id as $r10 => $s10) {
													if ($r9 == $s10) {
														if (judgequantity($need_option_type)) {
															$need_sub_id_filter[] = $s9["qty_minimum"] > 0 ? $s9["qty_minimum"] : 0;
														} else {
															$need_sub_id_filter[] = $s10;
														}
													}
												}
											}
										} else {
											foreach ($result_sub_id4 as $r11 => $s11) {
												foreach ($need_sub_id as $r12 => $s12) {
													if ($r11 == $s12) {
														unset($need_sub_id[$r12]);
													}
												}
											}
										}
									}
								}
							}
						}
					}
				}
			} else {
				if (!empty($sub_id)) {
					if ($condition_relation == "seq") {
						if (in_array($v, array_keys($sub_id))) {
							foreach ($result as $nn => $mm) {
								$result_relation = $mm["relation"];
								$result_sub_id = $mm["sub_id"];
								if ($mm["config_id"] == $config_id) {
									if ($result_relation == "seq") {
										foreach ($result_sub_id as $nnn => $mmm) {
											foreach ($need_sub_id as $kkk => $vvv) {
												if ($nnn == $vvv) {
													$need_sub_id_filter[] = $vvv;
												}
											}
										}
									} else {
										foreach ($result_sub_id as $nnn => $mmm) {
											foreach ($need_sub_id as $kkk => $vvv) {
												if ($nnn == $vvv) {
													unset($need_sub_id[$kkk]);
												}
											}
										}
									}
								}
							}
						}
					} else {
						if (!in_array($v, array_keys($sub_id))) {
							foreach ($result as $j => $h) {
								$result_relation2 = $h["relation"];
								$result_sub_id2 = $h["sub_id"];
								if ($h["config_id"] == $config_id) {
									if ($result_relation2 == "seq") {
										foreach ($result_sub_id2 as $jj => $hh) {
											foreach ($need_sub_id as $jjj => $hhh) {
												if ($jj == $hhh) {
													$need_sub_id_filter[] = $hhh;
												}
											}
										}
									} else {
										foreach ($result_sub_id2 as $jj => $hh) {
											foreach ($need_sub_id as $jjj => $hhh) {
												if ($jj == $hhh) {
													unset($need_sub_id[$jjj]);
												}
											}
										}
									}
								}
							}
						}
					}
				}
			}
		}
	}
	if ($need_sub_id_filter) {
		$need_sub_id = $need_sub_id_filter;
		unset($need_sub_id_filter);
	}
	if (!empty($need_sub_id)) {
		$configoptions_filter[$config_id] = array_shift($need_sub_id);
	} else {
		$configoptions_filter[$config_id] = 0;
	}
	return $configoptions_filter;
}
