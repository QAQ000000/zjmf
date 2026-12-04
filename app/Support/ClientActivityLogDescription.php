<?php

namespace App\Support;

final class ClientActivityLogDescription
{
    private const INNER_SPAN = ' class="el-link--inner"';
    private const SPAN_STYLE = ' style="display: block;height: 24px;line-height: 24px;"';
    private const HOST_ENTITIES = ['Invoice ID', 'User ID', 'Ticket ID'];

    // Each entry holds the website URL, the hash URL, and the hash theme's span attributes.
    private const LINKS = [
        'Invoice ID' => ['/billing', '#/finance', self::INNER_SPAN.self::SPAN_STYLE],
        'User ID' => ['/details', '#/personal-center', self::INNER_SPAN.self::SPAN_STYLE],
        'Host ID' => ['/servicedetail?id={id}', '#/server/log?id={id}', self::INNER_SPAN.self::SPAN_STYLE],
        'Order ID' => ['/billing', '#/finance?id={id}', self::INNER_SPAN],
        'Ticket ID' => ['/viewticket?tid={id}', '#/tickets/viewticket?tid={id}', self::INNER_SPAN.' '.self::SPAN_STYLE],
        'Transaction ID' => ['/billing', '#/finance', self::INNER_SPAN.' '.self::SPAN_STYLE],
    ];

    public static function render(mixed $value, bool $hostLog = false): mixed
    {
        if (!preg_match_all('/(?P<name>\w+ ID):(?P<digit>\d+)/', $value, $matches, PREG_SET_ORDER)) {
            return $value;
        }

        $website = defined('VIEW_TEMPLATE_WEBSITE') && VIEW_TEMPLATE_WEBSITE;
        foreach ($matches as $match) {
            $entity = $match['name'];
            if (!isset(self::LINKS[$entity]) || ($hostLog && !in_array($entity, self::HOST_ENTITIES, true))) {
                continue;
            }

            [$websiteUrl, $hashUrl, $hashSpan] = self::LINKS[$entity];
            $href = str_replace('{id}', $match['digit'], $website ? $websiteUrl : $hashUrl);
            $span = $website ? '' : $hashSpan;
            $label = $match[0];
            $link = '<a class="el-link el-link--primary is-underline" href="'.$href.'"><span'.$span.'>'.$label.'</span></a>';

            // Repeated and prefix-overlapping references also replace text in earlier links.
            $value = str_replace($label, $link, $value);
        }

        return $value;
    }
}
