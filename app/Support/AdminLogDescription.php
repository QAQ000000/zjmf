<?php

namespace App\Support;

final class AdminLogDescription
{
    private const ROUTES = [
        'Invoice ID' => '/bill-detail',
        'User ID' => '/customer-view/abstract',
        'FlowPacket ID' => '/dcim-traffic',
        'Promo_codeID' => '/promo-code-add',
        'Order ID' => '/order-detail',
        'Admin ID' => '/admin-edit',
        'News ID' => '/add-news',
        'TD ID' => '/new-work-order-dept',
        'Ticket ID' => '/support-ticket',
        'Product ID' => '/edit-product',
        'Create ID' => '/balance-details',
        'Transaction ID' => '/business-statement',
        'Role ID' => '/permissions-edit',
        'Group ID' => '/customer-group',
        'ProductGroup ID' => '/add-product-group',
        'Currency ID' => '/currency-settings',
    ];

    public static function rows(array $rows, string $field, bool $optionDetails = false, ?array $entities = null): array
    {
        $entities ??= [...array_keys(self::ROUTES), 'Host ID', 'PCG ID', 'Service ID'];
        foreach ($rows as &$row) {
            $description = (string) ($row[$field] ?? '');
            $row['description_parts'] = self::parts($description, $optionDetails, $entities);
            // Older admin builds display this field as HTML during a staged release or rollback.
            $row[$field] = htmlspecialchars($description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return $rows;
    }

    private static function parts(string $description, bool $optionDetails, array $entities): array
    {
        $parts = [];
        $offset = 0;
        preg_match_all('/(?<![A-Za-z0-9_])([A-Za-z_]+(?: ID|ID)):(\d+)(?![A-Za-z0-9_])/', $description, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as [[$text, $position], [$entity], [$id]]) {
            if (!in_array($entity, $entities, true) || ($id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) === false) {
                continue;
            }
            $link = self::link($entity, $id, $optionDetails);
            if (!$link) {
                continue;
            }
            if ($position > $offset) {
                $parts[] = ['text' => substr($description, $offset, $position - $offset)];
            }
            $parts[] = ['text' => $text, 'to' => $link];
            $offset = $position + strlen($text);
        }
        if ($offset < strlen($description)) {
            $parts[] = ['text' => substr($description, $offset)];
        }

        return $parts;
    }

    private static function link(string $entity, int $id, bool $optionDetails): ?array
    {
        if (isset(self::ROUTES[$entity])) {
            return ['path' => self::ROUTES[$entity], 'query' => ['id' => $id]];
        }
        if ($entity === 'Host ID') {
            $uid = (int) ThinkDbBridge::name('host')->where('id', $id)->value('uid');

            return $uid > 0 ? ['path' => '/customer-view/product-innerpage', 'query' => ['hid' => $id, 'id' => $uid]] : null;
        }
        if ($entity === 'PCG ID') {
            $groupId = (int) ThinkDbBridge::name('product_config_options')->where('id', $id)->value('gid');
            if ($groupId < 1) {
                return null;
            }

            return $optionDetails
                ? ['path' => '/edit-configurable-option1', 'query' => ['groupId' => $groupId, 'optionId' => $id]]
                : ['path' => '/edit-configurable-option-group', 'query' => ['groupId' => $groupId]];
        }

        $type = ThinkDbBridge::name('servers')->where('id', $id)->value('server_type');

        return match ($type) {
            'dcimcloud' => ['path' => '/zjmfcloud'],
            'dcim' => ['path' => '/dcim'],
            default => ['path' => '/add-server', 'query' => ['id' => $id]],
        };
    }
}
