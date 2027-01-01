<?php

namespace App\Services\Theme\Clientarea;

use App\Services\Clients\Home\AffiliateHistory;
use App\Services\Downloads\Home\ProductDownloads;
use App\Services\Tickets\Home\TicketMutations;
use App\Services\Tickets\Home\TicketQueries;
use App\Support\ContactPermissions;

final class SupportPages
{
    public function __construct(
        private readonly \Closure $view,
        private readonly \Closure $ajaxPages,
        private readonly mixed $ViewModel,
        private readonly \Closure $ticketUploadImage,
        private readonly \Closure $redirect,
    ) {}

    public function news(\think\Request $request)
    {
        $alias = trim((string) $request->alias);
        if ($alias !== "") {
            $model = \App\Support\ThinkDbBridge::name("news_type")->field("id")->where("alias", $alias)->find();
            $request->cate = $model["id"] ?? abort(404);
        }
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $keywords = $param["keywords"] ?? "";
        $cate = isset($param["cate"]) ? intval($param["cate"]) : 0;
        $params["limit"] = $limit;
        if (!empty($keywords)) {
            $params["search"] = $keywords;
            $params["page"] = $page;
            $params["data"] = "Search";
            $newsList = $this->ViewModel->newsSearch($params);
        } else {
            if (!empty($cate)) {
                $params["html2"] = $cate;
                $params["html3"] = $page;
                $params["data"] = "ListCate";
                $newsList = $this->ViewModel->newsListCate($params);
            } else {
                $params["html2"] = $page;
                $newsList = $this->ViewModel->newsList($params);
            }
        }
        abort_unless(is_array($newsList), 404);
        $newsCate = $this->ViewModel->newsCate();
        $data["NewsCate"] = $newsCate;
        $data["NewsList"] = $newsList["list"];
        $data["Title"] = get_title_lang("title_news");
        $data["Total"] = $newsList["count"];
        $data["Pages"] = ($this->ajaxPages)($newsList["list"], $limit, $page, $newsList["count"]);
        $data["Limit"] = $limit;
        return ($this->view)("news", $data);
    }

    public function newsview(\think\Request $request)
    {
        $param = $request->param();
        $params["html2"] = $param["id"] ?? 0;
        $data["ViewAnnouncement"] = $this->ViewModel->newsContent($params) ?: abort(404);
        if (!empty($data["ViewAnnouncement"]["label"])) {
            $data["ViewAnnouncement"]["label"] = array_filter(explode(",", $data["ViewAnnouncement"]["label"]));
        }
        $data["Title"] = $data["ViewAnnouncement"]["title"];
        return ($this->view)("newsview", $data);
    }

    public function knowledgebase(\think\Request $request)
    {
        $alias = trim((string) $request->alias);
        if ($alias !== "") {
            $model = \App\Support\ThinkDbBridge::name("news_type")->field("id")->where("alias", $alias)->find();
            $request->cate = $model ? $model["id"] : $request->cate;
        }
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $keywords = $param["keywords"] ?? "";
        $cate = isset($param["cate"]) ? intval($param["cate"]) : 0;
        $params["limit"] = $limit;
        if (!empty($keywords)) {
            $params["search"] = $keywords;
            $params["page"] = $page;
            $params["data"] = "Search";
            $helpList = $this->ViewModel->helpSearch($params);
        } else {
            if (!empty($cate)) {
                $params["html2"] = $cate;
                $params["html3"] = $page;
                $params["data"] = "ListCate";
                $helpList = $this->ViewModel->helpListCate($params);
            } else {
                $params["html2"] = $page;
                $helpList = $this->ViewModel->helpList($params);
            }
        }
        abort_unless(is_array($helpList), 404);
        $helpCate = $this->ViewModel->helpCate();
        $data["HelpCate"] = $helpCate;
        $data["HelpList"] = $helpList["list"];
        $data["Title"] = get_title_lang("title_knowledgebase");
        $data["Total"] = $helpList["count"];
        $data["Pages"] = ($this->ajaxPages)($helpList["list"], $limit, $page, $helpList["count"]);
        $data["Limit"] = $limit;
        return ($this->view)("knowledgebase", $data);
    }

    public function knowledgebaseview(\think\Request $request)
    {
        $param = $request->param();
        $params["html2"] = $param["id"] ?? 0;
        $data["KnowledgeBaseArticle"] = $this->ViewModel->helpContent($params) ?: abort(404);
        if (!empty($data["KnowledgeBaseArticle"]["label"])) {
            $data["KnowledgeBaseArticle"]["label"] = array_filter(explode(",", $data["KnowledgeBaseArticle"]["label"]));
        }
        $data["Title"] = $data["KnowledgeBaseArticle"]["title"];
        return ($this->view)("knowledgebaseview", $data);
    }

    public function supporttickets(\think\Request $request)
    {
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $orderby = strval($param["orderby"] ?? "") ?: "id";
        $sort = $param["sort"] ?? "DESC";
        $request->page = $page;
        $request->limit = $limit;
        $request->orderby = $orderby;
        $request->sort = $sort;
        $Ticket = app(TicketQueries::class);
        $getList = $Ticket->getList($request);
        $dataSupporttickets = $getList["data"]["list"] ?? [];
        $data["SupportTickets"] = $dataSupporttickets;
        $data["Title"] = get_title_lang("title_supporttickets");
        $data["Total"] = $getList["data"]["sum"] ?? 0;
        $data["Pages"] = ($this->ajaxPages)($dataSupporttickets, $limit, $page, $getList["data"]["sum"] ?? 0);
        $data["Limit"] = $limit;
        return ($this->view)("supporttickets", $data);
    }

    public function viewticket(\think\Request $request)
    {
        ContactPermissions::require($request->laravelRequest(), 'tickets');
        $Ticket = app(TicketQueries::class);
        if ($request->isPost()) {
            $uploadImage = ($this->ticketUploadImage)();
            if ($uploadImage["status"] !== 200) {
                $data["ErrorMsg"] = $uploadImage["msg"];
            } else {
                if ($uploadImage["attachment"]) {
                    $request->attachment = $uploadImage["attachment"];
                }
                $result = app(TicketMutations::class, ["lang" => home_system_lang()])->replyTicket($request);
                if ($result["status"] == 200) {
                    $data["SuccessMsg"] = $result["msg"];
                    return redirect("{$this->ViewModel->domain}/supporttickets");
                } else {
                    $data["ErrorMsg"] = $result["msg"];
                }
            }
        }
        $ticketDetail = $Ticket->ticketDetail($request);
        $data["ViewTicket"] = $ticketDetail["data"] ?? [];
        $data["Title"] = get_title_lang("title_viewticket");
        return ($this->view)("viewticket", $data);
    }

    public function submitticket(\think\Request $request)
    {
        ContactPermissions::require($request->laravelRequest(), 'tickets');
        $Ticket = app(TicketQueries::class);
        if ($request->isPost()) {
            $uploadImage = ($this->ticketUploadImage)();
            if ($uploadImage["status"] !== 200) {
                $data["ErrorMsg"] = $uploadImage["msg"];
            } else {
                if ($uploadImage["attachment"]) {
                    $request->attachment = $uploadImage["attachment"];
                }
                $result = app(TicketMutations::class, ["lang" => home_system_lang()])->createTicket($request);
                if ($result["status"] == 200) {
                    $data["SuccessMsg"] = $result["msg"];
                    return redirect("{$this->ViewModel->domain}/supporttickets");
                } else {
                    $data["ErrorMsg"] = $result["msg"] ?: "上传附件格式不正确";
                }
            }
        }
        $getOpenTicketPage = $Ticket->getOpenTicketPage($request);
        $getDepartmentList = $Ticket->getDepartmentList($request);
        $dataSubmitticket["ticketpage"] = $getOpenTicketPage["data"] ?? [];
        $dataSubmitticket["department"] = $getDepartmentList["data"] ?? [];
        $data["SubmitTicket"] = $dataSubmitticket;
        if ($request->dptid) {
            $ticketCustom = \App\Support\ThinkDbBridge::name("customfields")->where("relid", $request->dptid)->where("type", "ticket")->select()->toArray();
            foreach ($ticketCustom as $key => $val) {
                if ($val["fieldtype"] == "dropdown") {
                    $ticketCustom[$key]["dropdown_option"] = explode(",", $val["fieldoptions"]);
                }
            }
            $data["ticketCustom"] = $ticketCustom;
        }
        $data["Title"] = get_title_lang("title_submitticket");
        return ($this->view)("submitticket", $data);
    }

    public function affiliates(\think\Request $request)
    {
        if (configuration("affiliate_enabled") != 1) {
            return redirect("/clientarea");
        }
        $param = $request->param();
        $page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
        $limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
        $orderby = strval($param["orderby"] ?? "") ?: "id";
        $sort = $param["sort"] ?? "DESC";
        $action = isset($param["action"]) ? $param["action"] : "";
        $request->page = $page;
        $request->limit = $limit;
        $request->order = $orderby;
        $request->username = $param["keywords"] ?? "";
        $UserAffiliate = app(AffiliateHistory::class);
        $affpage = $UserAffiliate->affpage($request);
        $affindex = $UserAffiliate->affindex($request);
        $dataAffiliates["aff"] = $affpage["aff"] ?? 0;
        $dataAffiliates["data"] = $affindex["data"] ?? [];
        $dataAffiliates["datarr"] = $affindex["datarr"] ?? [];
        $dataAffiliates["is_withdraw"] = $affindex["is_withdraw"] ?? 0;
        $dataAffiliates["affiliate_withdraw"] = $affindex["affiliate_withdraw"] ?? 0;
        $dataAffiliates["is_open"] = configuration("affiliate_enabled");
        $data["Affiliates"] = $dataAffiliates;
        $data["Title"] = get_title_lang("title_affiliates");
        $data["Limit"] = $limit;
        if ($action == "affbuyrecord") {
            $affbuyrecord = $UserAffiliate->affbuyrecord($request);
            $dataAffbuyrecord = $affbuyrecord["data"] ?? [];
            $data["AffBuyRecord"] = $dataAffbuyrecord;
            $data["Total"] = ($affbuyrecord["total"] ?? 0);
            $data["Pages"] = ($this->ajaxPages)($dataAffbuyrecord, $limit, $page, ($affbuyrecord["total"] ?? 0));
            $data["Orderby"] = $orderby;
            $data["Sort"] = $sort;
            echo ($this->view)("affiliates/affbuyrecord", $data, ["autoinclude" => false]);
            exit;
        } elseif ($action == "withdrawrecord") {
            $withdrawrecord = $UserAffiliate->withdrawrecord($request);
            $dataWithdrawrecord = $withdrawrecord["data"] ?? [];
            $data["WithdrawRecord"] = $dataWithdrawrecord;
            $data["Total"] = ($withdrawrecord["total"] ?? 0);
            $data["Pages"] = ($this->ajaxPages)($dataWithdrawrecord, $limit, $page, ($withdrawrecord["total"] ?? 0));
            $data["Orderby"] = $orderby;
            $data["Sort"] = $sort;
            echo ($this->view)("affiliates/withdrawrecord", $data, ["autoinclude" => false]);
            exit;
        } elseif ($action == "useraffilist") {
            $useraffilist = $UserAffiliate->useraffilist($request);
            $dataUseraffilist = $useraffilist["data"]["rows"];
            $data["UserAffilist"] = $dataUseraffilist;
            $data["Total"] = $useraffilist["data"]["total"];
            $data["Pages"] = ($this->ajaxPages)($dataUseraffilist, $limit, $page, $useraffilist["data"]["total"]);
            $data["Orderby"] = $orderby;
            $data["Sort"] = $sort;
            echo ($this->view)("affiliates/useraffilist", $data, ["autoinclude" => false]);
            exit;
        }
        return ($this->view)("affiliates", $data);
    }

    public function downloads(\think\Request $request)
    {
        $param = $request->param();
        $action = $param["action"] ?? "";
        $Down = app(ProductDownloads::class);
        if ($action == "download") {
            $request->type = $request->type ?? 1;
            $download = $Down->productFile($request);
            if (is_array($download) && $download["status"] == 200) {
                $url = $this->ViewModel->domain . "/downloads?" . http_build_query(["action" => "download", "id" => $param["id"] ?? 0, "cate_id" => $param["cate_id"] ?? 0, "type" => 0]);
                think_cookie("downloads_location_url", $url);
                ($this->redirect)("/downloads");
            } else {
                if (is_array($download)) {
                    if (($download["type"] ?? 0) == 1) {
                        header("location:{$this->ViewModel->domain}/login");
                        exit;
                    } else {
                        $data["ErrorMsg"] = $download["msg"];
                    }
                } else {
                    return $download;
                }
            }
            if ($request->type == 0) {
                if (is_array($download) && $download["msg"]) {
                    $msg = $download["msg"];
                } else {
                    $msg = "";
                }
                return response($msg)->header("Content-Type", "text/plain; charset=UTF-8");
            }
        }
        $cates = $Down->cates($request);
        $dataDownloads["downloads"] = $cates["data"] ?? [];
        $data["Downloads"] = $dataDownloads;
        if (think_cookie("downloads_location_url")) {
            $data["Downloads"]["location_url"] = think_cookie("downloads_location_url");
            think_cookie("downloads_location_url", null);
        }
        $data["Title"] = get_title_lang("title_downloads");
        return ($this->view)("downloads", $data);
    }
}
