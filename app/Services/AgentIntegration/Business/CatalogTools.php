<?php

namespace App\Services\AgentIntegration\Business;

use App\Services\Catalog\PublicationSettings;
use App\Services\Logic\Product;
use App\Services\Logic\ProductEditWriter;
use App\Services\Products\StockAvailability;
use App\Services\Theme\ThemeOutput;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CatalogTools
{
    private const GROUP_READ = [1 => 'ProductController::editFirstGroupPage', 2 => 'ProductController::editGroupPage'];
    private const GROUP_WRITE = [1 => 'ProductController::saveProductFirstGroup', 2 => 'ProductController::saveProductGroup'];
    private const CATALOG_LIST = 'ProductController::getProuductlistPage';
    private const PRODUCT_EDIT = 'ProductController::edit';
    private const SALES = ['hidden', 'retired', 'is_featured', 'allow_qty', 'is_truename', 'is_bind_phone', 'cancel_control', 'clientscount'];
    private const STOCK = ['stock_control', 'qty'];

    public function __construct(
        private readonly PublicationSettings $publication,
        private readonly ProductEditWriter $writer,
        private readonly AgentCatalogPrices $prices,
        private readonly Product $cache,
    ) {}

    public static function definitions(): array
    {
        $id = ToolDefinition::id();
        $level = ['type' => 'integer', 'enum' => [1, 2]];
        $toggle = ['type' => 'integer', 'enum' => [0, 1]];
        $name = ['type' => 'string', 'minLength' => 1, 'maxLength' => 100];
        $filters = ToolDefinition::pagination() + ['search' => $name + ['description' => 'Name search.']];
        $group = ['group_id' => $id, 'level' => $level];
        $product = ['product_id' => $id];
        $groupChanges = [
            'name' => $name, 'hidden' => $toggle, 'parent_id' => $id,
            'headline' => ['type' => 'string', 'maxLength' => 100],
            'tagline' => ['type' => 'string', 'maxLength' => 100],
            'publication' => self::publicationDefinition('group'),
        ];
        $productChanges = array_fill_keys([...self::SALES, 'stock_control', 'clientscount_rule'], $toggle);
        $productChanges['clientscount'] = ['type' => 'integer', 'minimum' => 0, 'maximum' => 2147483647];
        $productChanges += ['name' => $name, 'group_id' => $id, 'qty' => $productChanges['clientscount'],
            'description' => ['type' => 'string', 'maxLength' => 12000], 'publication' => self::publicationDefinition('product')];

        return [
            'list_product_groups' => ToolDefinition::make(self::CATALOG_LIST, '商品分组查询',
                'List first- and second-level product groups by level, parent or name.',
                $filters + ['level' => $level, 'parent_id' => $id]),
            'get_product_group' => ToolDefinition::make(array_values(self::GROUP_READ), '商品分组详情',
                'Read a product group. Second-level groups include SEO/GEO publication settings.', $group,
                ['group_id', 'level'], 'group_id', permissionBy: ['selector' => 'level', 'cases' => self::GROUP_READ]),
            'update_product_group' => ToolDefinition::make(array_values(self::GROUP_WRITE), '编辑商品分组',
                'Patch a product group. First-level groups accept name and hidden only. Second-level groups also support a parent, headline, tagline and SEO/GEO.',
                $group + ['changes' => self::patch($groupChanges)], ['group_id', 'level', 'changes'], 'group_id',
                write: true, permissionBy: ['selector' => 'level', 'cases' => self::GROUP_WRITE]),
            'list_products' => ToolDefinition::make(self::CATALOG_LIST, '商品查询',
                'List products by name, second-level group and visibility.', $filters + ['group_id' => $id, 'hidden' => $toggle, 'retired' => $toggle],
                resourceKey: 'group_id'),
            'get_product' => ToolDefinition::make('ProductController::editPage', '商品详情',
                'Read product fields, stock, currency and billing cycle prices, and SEO/GEO settings.', $product, ['product_id'], 'product_id'),
            'update_product' => ToolDefinition::make(self::PRODUCT_EDIT, '编辑商品',
                'Patch product details, group, visibility, sales restrictions, stock or SEO/GEO. Provider-managed fields remain protected.',
                $product + ['changes' => self::patch($productChanges)], ['product_id', 'changes'], 'product_id', write: true),
            'update_product_prices' => ToolDefinition::make(self::PRODUCT_EDIT, '修改商品原价',
                'Patch original prices and setup fees for a local product. Use decimal strings; -1 disables a price cycle.',
                $product + ['prices' => AgentCatalogPrices::inputDefinition()], ['product_id', 'prices'], 'product_id', write: true),
        ];
    }

    public function execute(string $tool, array $inputs, array $admin): array
    {
        return match ($tool) {
            'list_product_groups' => $this->listGroups($inputs),
            'get_product_group' => $this->getGroup($inputs['level'], $inputs['group_id']),
            'update_product_group' => $this->updateGroup($inputs['level'], $inputs['group_id'], $inputs['changes']),
            'list_products' => $this->listProducts($inputs),
            'get_product' => $this->getProduct($inputs['product_id']),
            'update_product' => $this->updateProduct($inputs['product_id'], $inputs['changes']),
            'update_product_prices' => $this->updatePrices($inputs['product_id'], $inputs['prices']),
        };
    }

    private static function patch(array $properties): array
    {
        return ToolDefinition::object($properties) + ['minProperties' => 1];
    }

    private static function publicationDefinition(string $kind): array
    {
        $fields = $kind === 'group' ? PublicationSettings::FIELDS : array_diff(PublicationSettings::FIELDS, PublicationSettings::TEMPLATE_FIELDS);
        $properties = [];
        foreach ($fields as $name) {
            $properties[$name] = ['type' => 'string', 'maxLength' => in_array($name, ['seo_title', 'product_title_template'], true) ? 255 : 16000];
        }
        $properties['publish_mode'] = ['type' => 'string', 'enum' => $kind === 'group' ? ['on', 'off'] : ['inherit', 'off']];

        return self::patch($properties);
    }

    private function listGroups(array $input): array
    {
        $first = $this->groupQuery(1)->select('f.id', 'f.name', 'f.hidden', 'f.order')->selectRaw('1 as level, NULL as parent_id');
        $second = $this->groupQuery(2)->select('g.id', 'g.name', 'g.hidden', 'g.order')
            ->selectRaw('2 as level')->addSelect('g.gid as parent_id');
        $query = match ($input['level'] ?? null) {
            1 => $first,
            2 => $second,
            default => $first->unionAll($second),
        };
        $query = DB::query()->fromSub($query, 'groups');
        if (isset($input['parent_id'])) {
            $query->where('parent_id', $input['parent_id']);
        }
        $this->search($query, 'name', $input);

        return $this->page($query->orderBy('level')->orderBy('order')->orderBy('id'), $input);
    }

    private function getGroup(int $level, int $id): array
    {
        $group = $this->group($level, $id);
        $fields = $level === 1 ? ['id', 'name', 'hidden'] : ['id', 'name', 'headline', 'tagline', 'hidden', 'alias'];
        $result = Arr::only($group, $fields) + ['level' => $level];
        if ($level === 2) {
            $result['parent_id'] = (int) $group['gid'];
            $result['publication'] = Arr::only($this->publication->read('group', $id), PublicationSettings::FIELDS);
        }

        return $result;
    }

    private function updateGroup(int $level, int $id, array $changes): array
    {
        $current = $this->group($level, $id, lock: true);
        $this->name($changes);
        if ($level === 1 && array_diff(array_keys($changes), ['name', 'hidden'])) {
            throw ValidationException::withMessages(['changes' => '一级分组仅支持名称和显隐设置。']);
        }
        $publication = Arr::pull($changes, 'publication', []);
        if (isset($changes['parent_id'])) {
            $this->group(1, $changes['parent_id'], lock: true);
            $changes['gid'] = Arr::pull($changes, 'parent_id');
        }
        $changes = $this->changed($current, $changes);
        if ($changes) {
            DB::table($level === 1 ? 'product_first_groups' : 'product_groups')->where('id', $id)
                ->update($changes + ['update_time' => time()]);
            $this->invalidate();
        }
        $this->savePublication('group', $id, $publication);

        return ['group_id' => $id, 'level' => $level];
    }

    private function listProducts(array $input): array
    {
        $query = $this->productQuery()->select('p.id', 'p.name', 'p.gid as group_id', 'p.type', 'p.hidden', 'p.retired');
        $this->search($query, 'p.name', $input);
        foreach (['group_id' => 'gid', 'hidden' => 'hidden', 'retired' => 'retired'] as $param => $column) {
            if (isset($input[$param])) {
                $query->where('p.'.$column, $input[$param]);
            }
        }

        return $this->page($query->orderBy('p.order')->orderBy('p.id'), $input);
    }

    private function getProduct(int $id): array
    {
        $row = $this->product($id);
        $payType = json_decode($row['pay_type'], true);
        $publication = Arr::except($this->publication->read('product', $id), PublicationSettings::TEMPLATE_FIELDS);
        $parent = $this->publication->read('group', (int) $row['gid']);

        return Arr::only($row, ['id', 'type', 'name', ...self::SALES, ...self::STOCK]) + [
            'description' => (string) ($row['description'] ?? ''),
            'group_id' => (int) $row['gid'], 'billing_type' => $payType['pay_type'] ?? 'free',
            'clientscount_rule' => (int) ($payType['clientscount_rule'] ?? 0),
            'available_stock' => StockAvailability::quantity($row),
            'supplier_stock' => StockAvailability::supplierQuantity($row),
            'price_editable' => !AgentCatalogPrices::managedExternally($row),
            'prices' => $this->prices->read($row),
            'publication' => $publication, 'group_publish_mode' => $parent['publish_mode'],
        ];
    }

    private function updateProduct(int $id, array $changes): array
    {
        $product = $this->product($id, lock: true);
        $this->name($changes);
        $publication = Arr::pull($changes, 'publication', []);
        $this->requireEditableSales($product, $changes);
        if (isset($changes['group_id'])) {
            $group = $this->group(2, Arr::pull($changes, 'group_id'), lock: true);
            $changes['gid'] = (int) $group['id'];
        }
        if (isset($changes['description'])) {
            $changes['description'] = ThemeOutput::html($changes['description']);
        }
        if (isset($changes['clientscount_rule'])) {
            $rule = Arr::pull($changes, 'clientscount_rule');
            $payType = json_decode($product['pay_type']);
            if (!$payType instanceof \stdClass || (!getEdition() && $rule !== 0)) {
                throw ValidationException::withMessages(['clientscount_rule' => '无法修改该商品的购买数量计算规则。']);
            }
            if ((int) ($payType->clientscount_rule ?? 0) !== $rule) {
                $payType->clientscount_rule = $rule;
                $changes['pay_type'] = json_encode($payType, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            }
        }
        $changes = $this->changed($product, $changes);
        if ($changes) {
            $this->persistProduct($product, $changes);
        }
        $this->savePublication('product', $id, $publication);

        return ['product_id' => $id];
    }

    private function updatePrices(int $id, array $prices): array
    {
        $product = $this->product($id, lock: true);
        $this->prices->save($product, $prices);
        $this->persistProduct($product, []);

        return ['product_id' => $id];
    }

    private function requireEditableSales(array $product, array $changes): void
    {
        $resource = (int) $product['resource_pid'] > 0
            || ((int) $product['zjmf_api_id'] > 0 && (bool) DB::table('zjmf_finance_api')->where('id', $product['zjmf_api_id'])->value('is_resource'));
        $upstream = $product['api_type'] === 'zjmf_api';
        $blocked = ($upstream || $resource || $product['api_type'] === 'whmcs') ? self::STOCK : [];
        if ($resource || ($upstream && $product['upstream_auto_setup'] !== 'payment')) {
            $blocked = [...$blocked, ...self::SALES, 'clientscount_rule'];
        }
        if (array_intersect(array_keys($changes), $blocked)) {
            throw new ToolFailure('forbidden', '所选销售设置由上游控制。');
        }
    }

    private function savePublication(string $type, int $id, array $settings): void
    {
        if (!$settings) {
            return;
        }
        Validator::make(['publication' => $settings], PublicationSettings::rules($type))->validate();
        $this->publication->save($type, $id, $settings);
    }

    private function persistProduct(array $product, array $changes): void
    {
        $id = (int) $product['id'];
        $this->writer->saveProduct($id, $changes + ['update_time' => time(), 'location_version' => (int) $product['location_version'] + 1]);
        $this->invalidate($id);
    }

    private function invalidate(?int $id = null): void
    {
        DB::afterCommit(function () use ($id): void {
            try {
                if ($id !== null) {
                    $this->cache->deleteInfoCache();
                    $this->cache->deleteDetailCache($id);
                }
                $this->cache->deleteListCache();
            } catch (Throwable $error) {
                report($error);
            }
        });
    }

    private function name(array &$changes): void
    {
        if (isset($changes['name']) && ($changes['name'] = trim($changes['name'])) === '') {
            throw ValidationException::withMessages(['name' => '名称不能为空。']);
        }
    }

    private function groupQuery(int $level): Builder
    {
        $query = $level === 1 ? DB::table('product_first_groups as f')
            : DB::table('product_groups as g')->join('product_first_groups as f', 'f.id', '=', 'g.gid')->where('g.order_frm_tpl', '<>', 'uuid');
        if (file_exists(CMF_ROOT.'app/res/common.php') && function_exists('resourceCurl')) {
            $query->where('f.g_type', '<>', 'resource');
        }

        return $query;
    }

    private function productQuery(): Builder
    {
        return $this->groupQuery(2)->join('products as p', 'p.gid', '=', 'g.id')->where('p.p_uid', 0)
            ->whereNotIn('p.type', array_keys((array) config('developer_app_product_type', [])));
    }

    private function group(int $level, int $id, bool $lock = false): array
    {
        $alias = $level === 1 ? 'f' : 'g';
        $query = $this->groupQuery($level)->where($alias.'.id', $id);

        return $this->row($query, $alias, $lock);
    }

    private function product(int $id, bool $lock = false): array
    {
        return $this->row($this->productQuery()->where('p.id', $id), 'p', $lock);
    }

    private function row(Builder $query, string $alias, bool $lock): array
    {
        if ($lock) {
            $query->lockForUpdate();
        }
        $row = $query->first([$alias.'.*']);
        if (!$row) {
            throw new ToolFailure('not_found', '商品或分组不存在。');
        }

        return (array) $row;
    }

    private function search(Builder $query, string $column, array $input): void
    {
        if (isset($input['search'])) {
            $query->whereLike($column, '%'.trim($input['search']).'%');
        }
    }

    private function page(Builder $query, array $input): array
    {
        $page = $input['page'] ?? 1;
        $perPage = $input['per_page'] ?? 20;
        $total = $query->count();

        return ['items' => $query->forPage($page, $perPage)->get()->all(), 'page' => $page, 'per_page' => $perPage, 'total' => $total];
    }

    private function changed(array $old, array $changes): array
    {
        return array_filter($changes, static fn ($value, string $key): bool =>
            $value !== (is_int($value) ? (int) $old[$key] : (string) $old[$key]), ARRAY_FILTER_USE_BOTH);
    }
}
