<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\lms;

use mindstellar\listing\ListingStore;
use mindstellar\listing\PhotoStore;
use mindstellar\listing\VariantStore;

/**
 * What the shop says about the product behind a course.
 */
final class Products
{
    /** @var \Closure|null replaces the lookup in tests: fn(int[] $ids): array<int,array> */
    public static ?\Closure $finder = null;

    /**
     * One product, or null when it is not there or the site is not a shop.
     *
     * @return array{title:string,price:?int,currency:string,live:bool,url:string,image:string}|null
     */
    public static function find(int $itemId): ?array
    {
        return $itemId < 1 ? null : (self::many(array($itemId))[$itemId] ?? null);
    }

    /**
     * Several products by id; without $links the url, image (small) and photo (full size) are left out. The price is the most
     * a buyer can pay, so a product with one priced variant is never free.
     *
     * @param int[] $ids
     *
     * @return array<int,array{title:string,price:?int,currency:string,live:bool,url?:string,image?:string,photo?:string}>
     */
    public static function many(array $ids, bool $links = true): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if (self::$finder !== null) {
            return $ids === array() ? array() : (self::$finder)($ids);
        }
        if ($ids === array() || !osc_is_shop_mode()) {
            return array();
        }
        $cards    = ListingStore::cards($ids);
        $titles   = ListingStore::titles(array_keys($cards));
        $variants = VariantStore::ofItems(array_keys($cards));
        $photos   = array();
        foreach ($links ? PhotoStore::ofItems(array_keys($cards)) : array() as $row) {
            $id = (int) $row['fk_i_item_id'];
            if (!isset($photos[$id]) && str_starts_with((string) ($row['s_content_type'] ?? 'image/'), 'image/')) {
                $photos[$id] = $row;
            }
        }
        $out = array();
        foreach ($cards as $id => $card) {
            $out[$id] = array(
                'title'    => $titles[$id] ?? sprintf(__('Product %d', 'lms'), $id),
                'price'    => self::price($card['price'], $variants[$id] ?? array()),
                'currency' => (string) $card['currency'],
                'live'     => $card['live'],
            );
            if ($links) {
                $out[$id]['url']   = (string) osc_item_url_ns($id);
                $out[$id]['image'] = isset($photos[$id]) ? osc_get_resource_url($photos[$id], 'thumbnail') : '';
                $out[$id]['photo'] = isset($photos[$id]) ? osc_get_resource_url($photos[$id]) : '';
            }
        }

        return $out;
    }

    /**
     * The highest price among the variants, each falling back to the listing's; the listing's with none.
     *
     * @param array<int,array<string,mixed>> $variants
     */
    public static function price(?int $listing, array $variants): ?int
    {
        $top = null;
        foreach ($variants as $variant) {
            $own = is_numeric($variant['i_price'] ?? null) ? (int) $variant['i_price'] : $listing;
            if ($own === null) {
                return null;
            }
            $top = max($top ?? $own, $own);
        }

        return $variants === array() ? $listing : $top;
    }
}
