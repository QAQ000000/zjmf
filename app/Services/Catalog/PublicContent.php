<?php

namespace App\Services\Catalog;

use App\Services\Theme\ThemeOutput;
use League\CommonMark\CommonMarkConverter;
use League\CommonMark\Extension\Table\TableExtension;
use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\HtmlConverter;

/** HTML, downloadable Markdown and machine-readable offers share the same public facts. */
final class PublicContent
{
    public static function plain(string $html): string
    {
        $html = ThemeOutput::html($html);
        $html = preg_replace('~<(?:br|/p|/div|/li|/tr|/h[1-6])\b[^>]*>~i', "\n", $html);
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function html(string $markdown, bool $tables = false): string
    {
        $converter = new CommonMarkConverter([
            'html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 30,
        ]);
        if ($tables) {
            $converter->getEnvironment()->addExtension(new TableExtension());
        }
        return ThemeOutput::html((string) $converter->convert($markdown));
    }

    /** Normalize the business description only for public documents. */
    public function specification(string $source): array
    {
        if (trim($source) === '') {
            return ['markdown' => '', 'summary' => ''];
        }
        // Old imports can encode the entire HTML fragment once or twice.
        $markdownBlock = preg_match('/^\s*(?:```|~~~|#{1,6}\s|[-*+]\s|\d+\.\s)/u', $source);
        for ($i = 0; !$markdownBlock && $i < 2 && preg_match('/&(?:amp;)?(?:lt|#60|#x3c);\/?[a-z]/i', $source); $i++) {
            $source = html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if (!$markdownBlock && preg_match('~</?(?:p|br|div|span|b|strong|i|em|u|ol|ul|li|table|h[1-6]|hr|font|center|script|img|a)\b[^>]*>~i', $source)) {
            // The cart wraps these fragments in a list. Purifying orphan <li> strips their boundaries.
            if (preg_match('~<li\b~i', $source) && !preg_match('~<[ou]l\b~i', $source)) {
                $source = '<ul>'.$source.'</ul>';
            }
            $html = ThemeOutput::html($source);
        } else {
            $html = $this->html($source, tables: true);
        }

        // Round-trip standalone Markdown too, so unclosed blocks cannot swallow prices or purchase links.
        $converter = new HtmlConverter(['header_style' => 'atx', 'strip_tags' => true, 'strip_placeholder_links' => true]);
        $converter->getEnvironment()->addConverter(new TableConverter());
        $summary = self::plain(str_replace(['</td>', '</th>'], [' </td>', ' </th>'], $html));
        return ['markdown' => $converter->convert($html), 'summary' => mb_substr(trim(preg_replace('/\s+/u', ' ', $summary)), 0, 160)];
    }

    public function product(array $product): string
    {
        $lines = ['# '.$this->text($product['name']), ''];
        if ($product['introduction'] !== '') {
            array_push($lines, $this->text($product['introduction']), '');
        }
        array_push($lines, '所属分组：['.$this->text($product['group_name']).']('.$product['group_url'].')', '');
        if ($product['specification'] !== '') {
            array_push($lines, '## 商品说明', '', $product['specification'], '');
        }
        $this->supplement($lines, '分组补充说明', $product['group_content_markdown']);
        $this->supplement($lines, '商品补充说明', $product['content_markdown']);
        $configuration = $product['quote']['configuration'] ?? [];
        $lines[] = '## 默认配置';
        $lines[] = '';
        foreach ($configuration as $option) {
            $lines[] = '- '.$this->text($option['option_name']).'：'.$this->text($option['label'] ?? $option['value']);
        }
        if (!$configuration) {
            $lines[] = '采用商品基础配置，其他选配以订购页为准。';
        }
        array_push($lines, '', '## 公开原价', '', '状态：'.($product['in_stock'] ? '可订购' : '暂时缺货'), '',
            '以下为本站默认币种的游客售价，未使用客户折扣或优惠码；报价包含上述默认配置。', '');
        $currency = (string) ($product['currency']['code'] ?? '');
        foreach ($product['quote']['offers'] as $offer) {
            $costLabel = in_array($offer['cycle'], ['free', 'onetime'], true) ? '商品与默认配置费用' : '周期费用（含默认配置）';
            array_push($lines, '### '.$this->text($offer['cycle_label']), '',
                '- 首期合计：'.$offer['price'].' '.$this->text($currency),
                '- '.$costLabel.'：'.$offer['recurring_price'].' '.$this->text($currency),
                '- 一次性开通费：'.$offer['setup_fee'].' '.$this->text($currency), '');
        }
        if (!$product['quote']['offers']) {
            array_push($lines, '当前没有可确定的正式周期报价，请查看订购页。', '');
        }
        if ($trial = $product['quote']['trial']) {
            array_push($lines, '### 试用', '', '- 期限：'.$this->text((string) $trial['duration']).' '.($trial['unit'] === 'hour' ? '小时' : '天'),
                '- 试用首期合计：'.$trial['price'].' '.$this->text($currency),
                '- 试用开通费：'.$trial['setup_fee'].' '.$this->text($currency),
                '- 条件：'.$this->trialConditions($trial['conditions'] ?? []), '');
        }
        array_push($lines, '选配、税费和最终应付金额以提交订单时的报价为准。', '',
            '[前往订购]('.$product['purchase_url'].')', '', '来源：'.$product['url'], '',
            '商品资料更新时间：'.$this->date($product['updated_at']));
        return implode("\n", $lines)."\n";
    }

    public function group(array $group): string
    {
        $lines = ['# '.$this->text($group['name']), '', $this->text($group['description']), ''];
        $this->supplement($lines, '分组说明', $group['content_markdown']);
        array_push($lines, '## 商品与默认周期原价', '',
            '以下为默认配置的游客首期报价，未使用客户折扣或优惠码；完整周期和费用明细请进入商品介绍。', '');
        foreach ($group['products'] as $product) {
            $offer = $product['quote']['default_offer'];
            $price = $offer ? $offer['price'].' '.($product['currency']['code'] ?? '').' / '.$offer['cycle_label'] : '暂无正式周期报价';
            $lines[] = '- ['.$this->text($product['name']).']('.$product['url'].')：'.$this->text($price)
                .($product['in_stock'] ? '' : '（暂时缺货）').' · [Markdown]('.$product['url'].'.md)';
        }
        if (!$group['products']) {
            $lines[] = '本页暂无公开商品。';
        }
        array_push($lines, '', '第 '.$group['page'].' / '.$group['pages'].' 页', '');
        if ($group['page'] > 1) {
            $lines[] = '[上一页]('.$group['url'].'.md?page='.($group['page'] - 1).')';
        }
        if ($group['page'] < $group['pages']) {
            $lines[] = '[下一页]('.$group['url'].'.md?page='.($group['page'] + 1).')';
        }
        array_push($lines, '', '来源：'.$group['url'], '',
            '分组资料更新时间：'.$this->date($group['updated_at']));
        return implode("\n", $lines)."\n";
    }

    public function index(array $groups, PublicSite $site): string
    {
        $lines = ['# '.$this->text($site->name()).' 商品文档', '', '公开分组、商品说明与默认币种的游客报价。', ''];
        foreach ($groups['items'] as $group) {
            $lines[] = '- ['.$this->text($group['name']).']('.$group['url'].'.md)：'.$this->text($group['description']);
        }
        if ($groups['page'] < $groups['pages']) {
            $lines[] = "\n".'[下一页]('.$site->url('/catalog/index.md?page='.($groups['page'] + 1)).')';
        }
        return implode("\n", $lines)."\n";
    }

    public function structuredProduct(array $product): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $product['name'],
            'description' => $product['description'], 'url' => $product['url'], 'sku' => (string) $product['id'],
            'offers' => array_map(static fn ($offer) => [
                '@type' => 'Offer', 'name' => $offer['cycle_label'].'默认配置首期', 'price' => $offer['price'],
                'priceCurrency' => $product['currency']['code'], 'url' => $product['purchase_url'],
                'availability' => 'https://schema.org/'.($product['in_stock'] ? 'InStock' : 'OutOfStock'),
                'description' => (in_array($offer['cycle'], ['free', 'onetime'], true) ? '商品与默认配置费用 ' : '周期费用 ')
                    .$offer['recurring_price'].'；一次性开通费 '.$offer['setup_fee'].'；未使用客户折扣或优惠码。',
            ], $product['quote']['offers'])];
    }

    public function structuredGroup(array $group): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => $group['name'],
            'url' => $group['url'], 'description' => $group['description'], 'mainEntity' => [
                '@type' => 'ItemList', 'itemListElement' => array_map(static fn ($product, $index) => [
                    '@type' => 'ListItem', 'position' => ($group['page'] - 1) * PublicCatalogue::PAGE_SIZE + $index + 1,
                    'name' => $product['name'], 'url' => $product['url'],
                ], $group['products'], array_keys($group['products'])),
            ]];
    }

    private function supplement(array &$lines, string $heading, string $markdown): void
    {
        if (trim($markdown) !== '') {
            // HTML has no place in the downloadable Markdown; the HTML renderer also
            // disables raw tags and unsafe links. The editable source remains untouched.
            array_push($lines, '## '.$heading, '', strip_tags($markdown), '');
        }
    }

    private function text(string $value): string
    {
        return preg_replace('/([\\\\`*_{}\[\]<>#|])/u', '\\\\$1', $value);
    }

    private function trialConditions(array $conditions): string
    {
        $labels = ['realname' => '完成实名认证', 'wechat' => '绑定微信', 'phone' => '绑定手机', 'email' => '验证邮箱'];
        $text = implode('、', array_intersect_key($labels, array_flip($conditions)));
        return ($text !== '' ? $text.'；' : '').'具体资格与次数限制以订购页校验为准。';
    }

    private function date(int $timestamp): string
    {
        return $timestamp > 0 ? date('Y-m-d H:i:s P', $timestamp) : '未记录';
    }
}
