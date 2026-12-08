<?php

namespace app\home\model;

use App\Services\Theme\ClientViewData;
use App\Services\Theme\ContentViewData;
use App\Services\Theme\ProductCatalogueViewData;
use App\Services\Theme\SiteViewData;

class ViewModel extends \think\Model
{
    public function __construct()
    {
        $this->upload_url = CMF_ROOT . "/public/upload/news/";
        $this->domain = configuration("domain");
    }

    public function setting()
    {
        return array_merge(app(SiteViewData::class)->setting($this->domain), $this->businessUpload());
    }

    protected function businessUpload()
    {
        return app(SiteViewData::class)->businessUpload();
    }

    public function verify()
    {
        return app(ClientViewData::class)->verify();
    }

    public function userinfo($strjwt = "")
    {
        return app(ClientViewData::class)->userinfo($strjwt);
    }

    public function newsCate()
    {
        return $this->cateList(1);
    }

    public function helpCate()
    {
        return $this->cateList(2);
    }

    public function cateList($parent_id)
    {
        return app(ContentViewData::class)->cateList($parent_id);
    }

    public function newsList($param, $tagDataVal = [])
    {
        $param["tagDataVal"] = $tagDataVal;
        return $this->nList($param, 1);
    }

    public function newsListCate($param)
    {
        $param["data"] = "ListCate";
        return $this->nList($param, 1);
    }

    public function newsSearch($param)
    {
        $param["data"] = "Search";
        return $this->nList($param, 1);
    }

    public function helpList($param, $tagDataVal = [])
    {
        $param["tagDataVal"] = $tagDataVal;
        return $this->nList($param, 2);
    }

    public function helpListCate($param)
    {
        $param["data"] = "ListCate";
        return $this->nList($param, 2);
    }

    public function helpSearch($param)
    {
        $param["data"] = "Search";
        return $this->nList($param, 2);
    }

    public function nList($param, $cate_id)
    {
        return app(ContentViewData::class)->nList($param, $cate_id, $this->upload_url);
    }

    public function newsContent($param)
    {
        return $this->content($param["html2"], 1);
    }

    public function helpContent($param)
    {
        return $this->content($param["html2"], 2);
    }

    public function content($id, $cate_id)
    {
        return app(ContentViewData::class)->content($id, $cate_id, $this->upload_url);
    }

    public function currencyPriority($currencyId = "", $uid = "")
    {
        return app(ProductCatalogueViewData::class)->currencyPriority($currencyId, $uid);
    }

    public function firstGroups($param, $tagDataVal)
    {
        return app(ProductCatalogueViewData::class)->firstGroups($param, $tagDataVal);
    }

    public function secondGroups($param, $tagDataVal)
    {
        return app(ProductCatalogueViewData::class)->secondGroups($param, $tagDataVal);
    }

    public function productGroups($param, $tagDataVal)
    {
        if (is_array($tagDataVal) && count($tagDataVal) > 0) {
            return app(ProductCatalogueViewData::class)->product($param, $tagDataVal,
                fn ($currencyId, $uid) => $this->currencyPriority($currencyId, $uid), true);
        }
    }

    public function product($params, $tagDataVal)
    {
        return app(ProductCatalogueViewData::class)->product($params, $tagDataVal, fn ($currencyId, $uid) => $this->currencyPriority($currencyId, $uid));
    }

    public function getDepot()
    {
        return app(SiteViewData::class)->getDepot();
    }
}
