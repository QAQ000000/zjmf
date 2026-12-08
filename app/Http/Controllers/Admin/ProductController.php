<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ProductCreateRequest;
use App\Http\Requests\Admin\ProductBatchEditRequest;
use App\Http\Requests\Admin\ProductDownloadCategoryRequest;
use App\Http\Requests\Admin\ProductDownloadFileRequest;
use App\Http\Requests\Admin\ProductEditRequest;
use App\Http\Requests\Admin\ProductFirstGroupRequest;
use App\Http\Requests\Admin\ProductGroupRequest;
use App\Http\Requests\Admin\ProductManageDownloadsRequest;
use App\Services\Logic\AdminProductCatalog;
use App\Services\Logic\AdminProductEditor;
use App\Services\Logic\AdminProductWriter;
use App\Services\Logic\ProductEditException;
use Illuminate\Http\Request;

/**
 * @title 后台产品模块
 * @description 接口说明
 */
class ProductController extends AdminBaseController
{
	public function __construct(
		private readonly AdminProductCatalog $catalog,
		private readonly AdminProductWriter $writer,
		private readonly AdminProductEditor $editor,
	) {
		parent::__construct();
	}

	/**
	 * @title 产品服务列表页面
	 * @url /admin/product_list_page
	 * @method GET
	 * @see docs/api/admin-products.md#getprouductlistpage
	 */
	public function getProuductlistPage(Request $request)
	{
		return jsonrule($this->catalog->listProducts($request->input("keywords")));
	}

	protected function checkAccess($userId, ?string $action = null)
	{
		$action ??= $this->request->action();
		return parent::checkAccess($userId, strtolower($action) === "batchedit" ? "edit" : $action);
	}

	/** Batch patches use the existing product edit permission and never run full-product synchronization. */
	public function batchEdit(ProductBatchEditRequest $request)
	{
		$data = $request->validated();
		if ((int) ($data['changes']['catalog_publication'] ?? 0) === 1
			&& !parent::checkAccess((int) $request->attributes->get('admin_id'), 'saveProductGroup')) {
			return jsonrule(['status' => 401, 'msg' => '您没有修改商品分组的权限，不能批量开启公开介绍']);
		}
		return jsonrule($this->editor->batchEdit($data["ids"], $data["changes"]));
	}
	/**
	 * @title 一级分组排序修改
	 * @url /admin/update_firstgroupsort
	 * @method POST
	 * @see docs/api/admin-products.md#updatefirstgroupsort
	 */
	public function updateFirstGroupsort(Request $request)
	{
		$this->writer->reorder("product_first_groups", $request->input("gid"), $request->input("pre_gid"));
		return jsonrule(["status" => 200, "msg" => lang("修改排序成功")]);
	}
	/**
	 * @title 产品分组排序修改
	 * @url /admin/update_groupsort
	 * @method POST
	 * @see docs/api/admin-products.md#updategroupsort
	 */
	public function updateGroupsort(Request $request)
	{
		$this->writer->reorder("product_groups", $request->input("pid"), $request->input("pre_pid"), $request->input("gid"), $request->input("current_gid"));
		return jsonrule(["status" => 200, "msg" => lang("修改排序成功")]);
	}
	/**
	 * @title 产品排序修改
	 * @url /admin/update_productsort
	 * @method POST
	 * @see docs/api/admin-products.md#updateproductsort
	 */
	public function updateProductsort(Request $request)
	{
		$this->writer->reorder("products", $request->input("pid"), $request->input("pre_pid"), $request->input("gid"), $request->input("current_gid"));
		return jsonrule(["status" => 200, "msg" => lang("修改排序成功")]);
	}
	/**
	 * @title 产品分组添加页
	 * @url /admin/edit_product_group_page
	 * @method GET
	 * @see docs/api/admin-products.md#editgrouppage
	 */
	public function editGroupPage(Request $request)
	{
		return jsonrule($this->catalog->editGroupPage($request->only(["id", "type"])));
	}
	/**
	 * @title 保存产品分组信息
	 * @url /admin/save_product_group
	 * @method POST
	 * @see docs/api/admin-products.md#saveproductgroup
	 */
	public function saveProductGroup(ProductGroupRequest $request)
	{
		return jsonrule($this->writer->saveProductGroup($request->validated(), $this->lang));
	}
	/**
	 * @title 验证产品分组别名
	 * @url /admin/ check_product_as
	 * @method post
	 * @see docs/api/admin-products.md#checkalias
	 */
	public function checkAlias(Request $request)
	{
		$alias = trim($request->input("alias") ?? "");
		if (!$alias) {
			return json(["status" => 400, "msg" => "别名不能为空"]);
		}

		return json(["status" => 200, "msg" => "success", "data" => $this->catalog->aliasInUse($alias, $request->input("id")) ? 0 : 1]);
	}
	/**
	 * @title 一级分组添加页
	 * @url /admin/edit_product_first_group_page
	 * @method GET
	 * @see docs/api/admin-products.md#editfirstgrouppage
	 */
	public function editFirstGroupPage(Request $request)
	{
		return jsonrule($this->catalog->editFirstGroupPage($request->input("id")));
	}
	/**
	 * @title 保存一级分组信息
	 * @url /admin/save_product_first_group
	 * @method POST
	 * @see docs/api/admin-products.md#saveproductfirstgroup
	 */
	public function saveProductFirstGroup(ProductFirstGroupRequest $request)
	{
		return jsonrule($this->writer->saveProductFirstGroup($request->validated()));
	}
	/**
	 * @title 删除产品
	 * @url /admin/del_product/:id
	 * @method GET
	 * @see docs/api/admin-products.md#delete
	 */
	public function delete(Request $request)
	{
		$id = filter_var($request->input("id"), FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
		if ($id === false) {
			return jsonrule(["status" => 400, "msg" => lang("PRODUCT_CANNOT_BE_EMPTY")]);
		}
		$result = $this->writer->delete($id);
		if ($result["status"] !== 200) {
			return jsonrule($result);
		}
		active_log(sprintf($this->lang["Product_admin_delete"], $result["name"], $id));
		$logic = app(\App\Services\Logic\Product::class);
		$logic->deleteDetailCache([$id]);
		$logic->updateInfoCache();
		$logic->updateListCache([$id], true);
		return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
	}
	/**
	 * @title 删除产品组
	 * @url /admin/del_product_group/:id
	 * @method GET
	 * @see docs/api/admin-products.md#deletegroup
	 */
	public function deleteGroup(Request $request)
	{
		return jsonrule($this->writer->deleteGroup($request->input("id"), $this->lang["Product_admin_deleteGroup"]));
	}
	/**
	 * @title 删除一级组
	 * @url /admin/del_product_first_group
	 * @method GET
	 * @see docs/api/admin-products.md#deletefirstgroup
	 */
	public function deleteFirstGroup(Request $request)
	{
		return jsonrule($this->writer->deleteFirstGroup($request->input("id")));
	}
	/**
	 * @title 复制产品页面
	 * @url /admin/product_duplicate_page
	 * @method GET
	 * @see docs/api/admin-products.md#duplicatepage
	 */
	public function duplicatePage()
	{
		return jsonrule(["status" => 200, "data" => []]);
	}
	/**
	 * @title 复制产品
	 * @url /admin/product_duplicate
	 * @method GET
	 * @see docs/api/admin-products.md#duplicate
	 */
	public function duplicate(Request $request)
	{
		return jsonrule($this->writer->duplicate($request->input("existingproduct"), $request->input("newproductname"), $this->lang["Product_admin_duplicate"]));
	}
	/**
	 * @title 产品添加页面
	 * @url /admin/add_product_page
	 * @method GET
	 * @see docs/api/admin-products.md#addpage
	 */
	public function addPage()
	{
		return jsonrule($this->catalog->addPage());
	}
	/**
	 * @title 创建产品
	 * @url /admin/create_product
	 * @method POST
	 * @see docs/api/admin-products.md#create
	 */
	public function create(ProductCreateRequest $request)
	{
		return jsonrule($this->writer->create($request->validated(), $request->getScheme() . "://" . $request->getHost(), $this->lang["Product_admin_create"]));
	}
	/**
	 * @title 获取上游产品
	 * @url /admin/get_upstream_products
	 * @method GET
	 * @see docs/api/admin-products.md#getupstreamproducts
	 */
	public function getUpstreamProducts(Request $request)
	{
		return jsonrule($this->catalog->getUpstreamProducts($request->only(["id"])));
	}
	/**
	 * @title 同步上游产品信息 TODO 基础信息同步,上游产品信息变更 无法 定位具体某个字段改变,所以只要满足同步条件,就会覆盖产品的所有信息(包括之前用户自己修改的)
	 * @url /admin/product/sync_product_info
	 * @method POST
	 * @see docs/api/admin-products.md#syncproductinfo
	 */
	public function syncProductInfo(Request $request)
	{
		return jsonrule($this->writer->syncProductInfo($request->only([
			"pid", "upstream_pid", "zjmf_finance_api_id", "api_type", "rate",
			"upstream_price_type", "upstream_price_value", "timeout", "page_type",
		])));
	}
	/**
	 * @title 产品编辑页面
	 * @url /admin/edit_product_page/:id
	 * @method GET
	 * @see docs/api/admin-products.md#editpage
	 */
	public function editPage(Request $request)
	{
		return jsonrule($this->catalog->editPage((int) $request->input("id", $request->route("id") ?? 0), (int) ($request->input("type_view") ?? 1), $request->getScheme() . "://" . $request->getHost()));
	}
	/**
	 * @title 保存产品信息
	 * @url /admin/edit_product
	 * @method POST
	 * @see docs/api/admin-products.md#edit
	 */
	public function edit(ProductEditRequest $request)
	{
		return $this->saveProductEdit($request->validated());
	}

	public function editResProduct(ProductEditRequest $request)
	{
		return $this->saveProductEdit($request->validated(), resource: true);
	}

	private function saveProductEdit(array $data, bool $resource = false)
	{
		try {
			$result = $this->editor->save($data, $this->lang, $resource);
		} catch (ProductEditException $e) {
			return $this->productEditError($e);
		}

		$resource = $result["resource"];
		$this->afterProductEdit($result["id"], $resource ? null : ($result["description"] ?: "什么都没修改"));
		return jsonrule(["status" => 200, "msg" => $resource ? "编辑成功" : lang("EDIT SUCCESS")]);
	}

	private function productEditError(ProductEditException $e)
	{
		$error = ["status" => $e->getCode(), "msg" => $e->getMessage()];
		return $e->navigation ? jsons($error) : jsonrule($error);
	}

	private function afterProductEdit(int $id, ?string $description = null): void
	{
		if ($description !== null) {
			try {
				active_log(sprintf($this->lang["Product_admin_edit"], $id, $description));
			} catch (\Throwable $e) {
				report($e);
			}
		}

		try {
			(new \app\common\logic\Product())->updateCache([$id]);
		} catch (\Throwable $e) {
			report($e);
		}
	}

	/**
	 * @title 保存产品库存
	 * @url /admin/edit_stock
	 * @method POST
	 * @see docs/api/admin-products.md#editstock
	 */
	public function editStock(Request $request)
	{
		return jsonrule($this->writer->editStock($request->only(["id", "qty"])));
	}
	/**
	 * @title 获取上游产品成本价
	 * @url /admin/product/get_upstream_price
	 * @method GET
	 * @see docs/api/admin-products.md#getupstreamprice
	 */
	public function getUpstreamPrice(Request $request)
	{
		return jsonrule($this->catalog->getUpstreamPrice((int) $request->input("pid")));
	}
	/**
	 * @title 选择类型
	 * @url /admin/product/select_type
	 * @method POST
	 * @see docs/api/admin-products.md#selecttype
	 */
	public function selectType(Request $request)
	{
		return jsonrule($this->catalog->selectType($request->input("type")));
	}
	/**
	 * @title 删除自定义字段
	 * @url /admin/product_del_custom
	 * @method POST
	 * @see docs/api/admin-products.md#delcustomfield
	 */
	public function delCustomField(Request $request)
	{
		return jsonrule($this->writer->delCustomField($request->input("id")));
	}
	/**
	 * @title 关联相关下载
	 * @url /admin/product_manage_downloads
	 * @method POST
	 * @see docs/api/admin-products.md#managedownloads
	 */
	public function managedownloads(ProductManageDownloadsRequest $request)
	{
		$result = $this->writer->manageDownloads($request->validated());
		return $result === null ? null : jsonrule($result);
	}
	/**
	 * @title 返回可用文件列表
	 * @url /admin/product_selectcates
	 * @method GET
	 * @see docs/api/admin-products.md#selectcates
	 */
	public function selectcates(Request $request)
	{
		$productid = (int) $request->input("productid");
		$logic_download = new \app\common\logic\Download();
		$cats_data["selectno"] = $logic_download->getCatsProduct($productid);
		$cats_data["select"] = $logic_download->getCatsProductselect($productid);
		return jsonrule(["status" => 200, "data" => $cats_data]);
	}
	/**
	 * @title 返回文件下载列表
	 * @url /admin/product_downloadcates
	 * @method GET
	 * @see docs/api/admin-products.md#downloadcates
	 */
	public function downloadcates(Request $request)
	{
		return jsonrule($this->catalog->downloadcates((int) $request->input("productid")));
	}
	/**
	 * @title 添加分类
	 * @url /admin/product_downloadcats
	 * @method POST
	 * @see docs/api/admin-products.md#adddownloadcats
	 */
	public function addDownloadcats(ProductDownloadCategoryRequest $request)
	{
		return jsonrule($this->writer->addDownloadCategory($request->validated()));
	}
	/**
	 * @title 添加文件,同时关联到产品中
	 * @url /admin/product_add_downloadflie
	 * @method POST
	 * @see docs/api/admin-products.md#adddownloadflie
	 */
	public function addDownloadFlie(ProductDownloadFileRequest $request)
	{
		return jsonrule($this->writer->addDownloadFile($request->validated()));
	}
	/**
	 * @title 产品分组列表页
	 * @url /admin/product/productgroup
	 * @method GET
	 * @see docs/api/admin-products.md#grouplist
	 */
	public function groupList(Request $request)
	{
		return jsonrule($this->catalog->listDiscountGroups($request->only(["page", "limit", "order", "sort", "group_name"])));
	}
	/**
	 * @title 添加分组页面
	 * @url /admin/product/add_productgrouppage
	 * @method GET
	 * @see docs/api/admin-products.md#addproductgrouppage
	 */
	public function addProductgroupPage()
	{
		return jsonrule($this->catalog->addProductgroupPage());
	}
	/**
	 * @title 添加分组
	 * @url /admin/product/add_productgroup
	 * @method POST
	 * @see docs/api/admin-products.md#addproductgroup
	 */
	public function addProductgroup(Request $request)
	{
		return json($this->writer->addDiscountGroup($request->only(["group_name", "pids"]), $this->lang["Product_admin_addProductgroup"]));
	}
	/**
	 * @title 编辑分组页面
	 * @url /admin/product/edit_productgrouppage
	 * @method get
	 * @see docs/api/admin-products.md#editproductgrouppage
	 */
	public function editProductgroupPage(Request $request)
	{
		return jsonrule($this->catalog->editProductgroupPage((int) $request->input("id")));
	}
	/**
	 * @title 编辑分组
	 * @url /admin/product/edit_productgroup
	 * @method post
	 * @see docs/api/admin-products.md#editproductgroup
	 */
	public function editProductgroup(Request $request)
	{
		try {
			return json($this->writer->editDiscountGroup($request->only(["id", "group_name", "pids"]), $this->lang["Product_admin_editProductgroup"]));
		} catch (\Exception $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 删除分组
	 * @url /admin/product/del_productgroup
	 * @method get
	 * @see docs/api/admin-products.md#delproductgroup
	 */
	public function delProductgroup(Request $request)
	{
		return jsonrule($this->writer->deleteDiscountGroup((int) $request->input("id"), $this->lang["Product_admin_delProductgroup"]));
	}
	/**
	 * @title 折扣列表
	 * @url /admin/product/zklist_page
	 * @method GET
	 * @see docs/api/admin-products.md#zklistpage
	 */
	public function zklistPage()
	{
		return jsonrule(["status" => 200, "clientsgroup" => $this->catalog->discountGrid(), "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 编辑客户产品分组的金额
	 * @url /admin/product/edit_userproductgroup
	 * @method post
	 * @see docs/api/admin-products.md#edituserproductgroup
	 */
	public function editUserProductgroup(Request $request)
	{
		try {
			return json($this->writer->editDiscount($request->only(["id", "type", "bates", "products", "user"]), $this->lang));
		} catch (\Exception $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}

	/**
	 * @title 上游 API 列表
	 * @method 混合
	 * @see docs/api/admin-products.md#getapilist
	 */
	public function getApiList()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（上游 API 列表）"]);
	}

}
