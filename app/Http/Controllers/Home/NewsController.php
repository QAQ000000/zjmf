<?php

namespace App\Http\Controllers\Home;

use App\Services\Content\ArticleWriter;
use App\Services\Content\PublicArticles;
use Illuminate\Http\JsonResponse;

/**
 * @title 前台新闻
 * @description 接口说明
 */
class NewsController extends \cmf\controller\HomeBaseController
{
	protected $upload_path = "";
	protected $upload_url = "";
	protected function initialize()
	{
		parent::initialize();
		$this->upload_url = $this->request->host() . "/upload/news/";
		$this->upload_path = CMF_ROOT . "/public/upload/news/";
	}
	/**
	 * @title 新闻分类
	 */
	public function newsCate()
	{
		return $this->cateList(1);
	}
	/**
	 * @title 帮助分类
	 */
	public function helpCate()
	{
		return $this->cateList(2);
	}
	/**
	 * @title 分类
	 */
	public function cateList($parent_id)
	{
		$list = \App\Support\ThinkDbBridge::name("news_type")->field("id,title")->where(["hidden" => 0, "parent_id" => $parent_id])->order("id", "DESC")->select()->toArray();
		$data = [];
		foreach ($list as $k => $v) {
			$data[$k] = $v;
		}
		return $data;
	}
	/**
	 * @title 新闻列表页
	 * @description 接口说明:新闻列表页
	 * @param name:parent_id type:int  require:0  default:1 other: desc:分类id
	 * @param name:page type:int  require:0  default:1 other: desc:页码
	 * @param name:limit type:int  require:0  default:1 other: desc:每页个数
	 * @param name:search type:string  require:0  default: other: desc:搜索关键词
	 * @return list:新闻数据@
	 * @list  id:文章id
	 * @list  title:新闻标题
	 * @list  description:描述
	 * @list  head_img:封面图片
	 * @return pagecount:每页显示条数
	 * @return page:当前页码
	 * @return total_page:总页码
	 * @return count:总新闻数量
	 * @author 萧十一郎
	 * @url news/list
	 * @method GET
	 */
	public function getList(\think\Request $request)
	{
		return $this->articleList($request->param(), false);
	}
	/**
	 * @title 工单帮助首页
	 * @description 接口说明:工单帮助首页
	 * @return id:新闻分类id
	 * @return title:新闻分类标题
	 * @return list:帮助数据@
	 * @list  id:文章id
	 * @list  title:新闻分类标题
	 * @list  description:描述
	 * @list  head_img:封面图片
	 * @author 萧十一郎
	 * @url news/notice
	 * @method GET
	 */
	public function getNotice(\think\Request $request)
	{
		$list = PublicArticles::categories(2)->get()->map(static fn ($row) => (array) $row)->all();
		// Keep each legacy LIMIT selection in one statement without loading every article.
		$query = null;
		foreach ($list as $category) {
			$articles = \Illuminate\Support\Facades\DB::table("news_menu")->where("parent_id", $category["id"])->where("hidden", '0')->limit(5);
			if ($query === null) {
				$query = $articles;
			} else {
				$query->unionAll($articles);
			}
		}
		$articlesByCategory = [];
		foreach ($query?->get() ?? [] as $article) {
			$articlesByCategory[$article->parent_id][] = (array) $article;
		}
		foreach ($list as &$v) {
			$v["list"] = $articlesByCategory[$v["id"]] ?? [];
		}
		return json(["status" => 200, "data" => $list]);
	}
	/**
	 * @title 获取新闻内容
	 * @description 接口说明:新闻页面数据，返回文章，和分类数据
	 * @param .name:id type:int  require:0  default: other: desc:新闻id
	 * @return new_content:新闻数据
	 * @new_content  id:新闻id
	 * @new_content  parent_id:新闻分类id
	 * @new_content  title:新闻标题
	 * @new_content  keywords:新闻关键字
	 * @new_content  description:新闻描述
	 * @new_content  read:新闻阅读量
	 * @new_content  head_img:新闻封面图
	 * @new_content  content:新闻内容(转义后)
	 * @new_content  hidden:是否隐藏
	 * @new_content  sort:排序
	 * @return cat_data:分类数据
	 * @cat_data  id:分类id
	 * @cat_data  title:分类名称
	 * @return  next:下一个对象，如果没有则为空对象
	 * @return  prev:上一个
	 * @author 萧十一郎
	 * @url news/content
	 * @method GET
	 */
	public function getContent(\think\Request $request)
	{
		return $this->articleDetail((int) $request->param('id'), true);
	}
	/**
	 * @title 新闻分类所有数据
	 * @description 接口说明:新闻分类所有数据
	 * @param name:parent_id type:int  require:0  default: other: desc:父级id，默认获取所有分页数据，此参数传0获取所有顶级分类，1获取新闻分类数据，2获取公告数据
	 * @param name:status type:string  require:0  default: other: desc:搜索状态
	 * @return list:分类数据@
	 * @list  id:分类id
	 * @list  parent_id:父级id
	 * @list  title:分类名
	 * @list  status:是否禁用(1/0)
	 * @list  sort:排序id
	 * @list  list:子集数据
	 * @author 萧十一郎
	 * @url /news/catelist
	 * @method GET
	 */
	public function getCateList()
	{
		$param = $this->request->param();
		$where = [];
		if (isset($param["status"])) {
			$where[] = ["status", "=", \intval($param["status"])];
		}
		if (isset($param["parent_id"])) {
			$where[] = ["parent_id", "=", \intval($param["parent_id"])];
		}
		$list = \App\Support\ThinkDbBridge::name("news_type")->where($where)->order("parent_id", "ASC")->select()->toArray();
		$counts = \App\Services\Theme\ContentViewData::categoryCounts(array_column($list, "id"), false);
		$data = [];
		foreach ($list as $v) {
			if ($v["parent_id"] > 0 && isset($data[$v["parent_id"]])) {
				$v["count"] = $counts[$v["id"]] ?? 0;
				$data[$v["parent_id"]]["list"] = [];
				$data[$v["parent_id"]]["list"][] = $v;
			} else {
				$v["count"] = $counts[$v["id"]] ?? 0;
				$data[$v["id"]] = $v;
			}
		}
		return jsonrule(["status" => 200, "data" => array_values($data)]);
	}
	private function getCats()
	{
		$cat_data = \App\Support\ThinkDbBridge::name("news_type")->select()->toArray();
		return $cat_data;
	}
	/**
	 * @title 公告列表页
	 * @description 接口说明:新闻列表页
	 * @param name:parent_id type:int  require:0  default:1 other: desc:分类id
	 * @param name:page type:int  require:0  default:1 other: desc:页码
	 * @param name:limit type:int  require:0  default:1 other: desc:每页个数
	 * @param name:search type:string  require:0  default: other: desc:搜索关键词
	 * @return list:新闻数据@
	 * @list  id:文章id
	 * @list  title:新闻标题
	 * @list  description:描述
	 * @list  head_img:封面图片
	 * @return pagecount:每页显示条数
	 * @return page:当前页码
	 * @return total_page:总页码
	 * @return count:总新闻数量
	 * @author 萧十一郎
	 * @url notice/list
	 * @method GET
	 */
	public function getNoticeList(\think\Request $request)
	{
		return $this->articleList($request->param(), true);
	}
	/**
	 * @title 获取公告内容
	 * @description 接口说明:新闻页面数据，返回文章，和分类数据
	 * @param .name:id type:int  require:0  default: other: desc:公告id
	 * @return new_content:新闻数据
	 * @new_content  id:新闻id
	 * @new_content  parent_id:新闻分类id
	 * @new_content  title:新闻标题
	 * @new_content  keywords:新闻关键字
	 * @new_content  description:新闻描述
	 * @new_content  read:新闻阅读量
	 * @new_content  head_img:新闻封面图
	 * @new_content  content:新闻内容(转义后)
	 * @new_content  hidden:是否隐藏
	 * @new_content  sort:排序
	 * @return cat_data:分类数据
	 * @cat_data  id:分类id
	 * @cat_data  title:分类名称
	 * @return  next:下一个对象，如果没有则为空对象
	 * @return  prev:上一个
	 * @author 萧十一郎
	 * @url notice/content
	 * @method GET
	 */
	public function getNoticeContent(\think\Request $request)
	{
		return $this->articleDetail((int) $request->param('id'), false);
	}

	private function articleList(array $input, bool $plain): JsonResponse
	{
		$page = max(1, (int) ($input['page'] ?? 1));
		$limit = max(1, (int) ($input['limit'] ?? 10) ?: 10);
		$parentId = (int) ($input['parent_id'] ?? 0);
		$search = $input['search'] ?? '';
		$query = PublicArticles::query()->leftJoin('news as n', 'n.relid', '=', 'm.id');
		if (in_array($parentId, [1, 2], true)) {
			$query->whereIn('m.parent_id', PublicArticles::categories($parentId, includeRoots: true)->select('id'));
		} elseif ($parentId > 0) {
			$query->where('m.parent_id', $parentId);
		}
		if (is_string($search) && $search !== '') {
			$pattern = '%'.$search.'%';
			$query->where(static fn ($match) => $match->where('n.content', 'like', $pattern)->orWhere('m.title', 'like', $pattern));
		}
		$count = $query->count();
		$list = $query->orderByDesc('m.push_time')->forPage($page, $limit)->get(['m.*', 'n.content'])->map(function ($article) use ($plain): array {
			$article->head_img = $article->head_img ? $this->upload_url.$article->head_img : '';
			if ($plain) {
				$article->content = strip_tags(ArticleWriter::decodeBody($article->content));
			}

			return (array) $article + ['news.content' => ''];
		})->all();

		return response()->json(['status' => 200, 'data' => [
			'list' => $list, 'pagecount' => 9, 'page' => $page, 'search' => $search,
			'total_page' => ceil($count / 9), 'count' => $count,
		]]);
	}

	private function articleDetail(int $id, bool $includeRelated): JsonResponse
	{
		$row = PublicArticles::query()->leftJoin('news as n', 'n.relid', '=', 'm.id')
			->join('news_type as c', 'c.id', '=', 'm.parent_id')->where('m.id', $id)->first(['m.*', 'n.content', 'c.parent_id as section_id']);
		if (!$row) {
			return response()->json(['status' => 406, 'msg' => '新闻未找到']);
		}
		$neighbors = (int) $row->section_id === 1
			? PublicArticles::query(1) : PublicArticles::query()->where('m.parent_id', $row->parent_id);
		unset($row->section_id);
		$row->head_img = $row->head_img ? $this->upload_url.$row->head_img : '';
		$row->content = ArticleWriter::decodeBody($row->content);
		$result = [
			'new_content' => $row,
			'next' => (clone $neighbors)->where('m.push_time', '>', $row->push_time)->orderBy('m.push_time')->first(['m.*']),
			'prev' => (clone $neighbors)->where('m.push_time', '<', $row->push_time)->orderByDesc('m.push_time')->first(['m.*']),
		];
		if ($includeRelated) {
			$result['relevant'] = $neighbors->where('m.id', '<>', $id)->orderByDesc('m.push_time')->limit(3)->get(['m.*']);
		}

		return response()->json(['status' => 200, 'data' => $result]);
	}
}
