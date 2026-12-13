<?php

namespace App\Services\Clients\Home;

final class ProfileLocations
{
    public function areas()
    {
        $areas = model("Areas")->listQuery();
        return json(["msg" => "ok", "status" => 200, "data" => $areas]);
    }

    public function country()
    {
        $arr = config("country.country");
        return json(["data" => $arr, "status" => 200, "msg" => "ok"]);
    }

    public function getAreas()
    {
        $country = config("country.country");
        $areas = \App\Support\ThinkDbBridge::name("areas")->field("area_id,pid,name")->where("show", 1)->where("data_flag", 1)->select()->toArray();
        $areas = getStructuredTree($areas);
        return jsons(["status" => 200, "msg" => \lang("SUCCESS MESSAGE"), "data" => ["areas" => $areas, "country" => $country]]);
    }
}
