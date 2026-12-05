<?php

namespace app\admin\model;

/**
 * ThinkCMF 后台菜单模型（迁移兼容层）。
 *
 * 原实现位于 vendor/thinkcmf/cmf-app/src/admin/model/AdminMenuModel.php，
 * 包含 adminMenu()/getTree() 等菜单树构建方法，依赖 CMF 的权限与 URL 生成函数。
 *
 * 为旧后台首页提供核心菜单树；已退役的扩展插件菜单不再输出。
 */
class AdminMenuModel extends \think\Model
{
    protected $table = 'admin_menu';
    protected $pk = 'id';

    /**
     * 后台菜单树。
     *
     * 保留 TP5 版本的数据结构（id+app 作为键，items 挂子节点），
     * 供 IndexController 渲染后台导航使用。
     */
    public function menuTree(): array
    {
        return $this->getTree(0) ?: [];
    }

    protected function getTree(int $myId, string $parent = '', int $level = 1): array|false
    {
        $rows = \App\Support\ThinkDbBridge::name('admin_menu')
            ->where('parent_id', $myId)
            ->where('status', 1)
            ->order('list_order', 'asc')
            ->select()
            ->toArray();

        if (empty($rows)) {
            return false;
        }

        $level++;
        $ret = [];
        foreach ($rows as $row) {
            if (preg_match('~^(?:plugins?|addons|behavior)(?:/|$)~i', (string) $row['app'])
                || in_array(strtolower((string) $row['controller']), [
                    'viewplugins', 'viewpluginscontroller', 'appstore', 'appstorecontroller', 'developer', 'developercontroller',
                ], true)) {
                continue;
            }
            $id = $row['id'];
            $app = str_replace('/', '_', (string) $row['app']);
            $key = $id . $app;

            $ret[$key] = [
                'icon'   => $row['icon'],
                'id'     => $key,
                'name'   => $row['name'],
                'parent' => $parent,
                'url'    => $this->buildUrl($row),
                'lang'   => strtoupper($app . '_' . ucwords((string) $row['controller']) . '_' . $row['action']),
            ];

            // 后台界面只支持三层，超出层级不再展开
            if ($level <= 3) {
                $child = $this->getTree((int) $id, (string) $id, $level);
                if ($child) {
                    $ret[$key]['items'] = $child;
                }
            }
        }

        return $ret;
    }

    protected function buildUrl(array $row): string
    {
        $app = (string) $row['app'];
        $controller = ucwords((string) $row['controller']);
        $action = (string) $row['action'];
        $params = !empty($row['param']) ? htmlspecialchars_decode((string) $row['param']) : '';

        return '/' . $app . '/' . $controller . '/' . $action . $params;
    }
}
