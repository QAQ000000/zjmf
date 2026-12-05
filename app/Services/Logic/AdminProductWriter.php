<?php

namespace App\Services\Logic;

/** Backward-compatible entry points for the existing product requests and legacy aliases. */
final class AdminProductWriter
{
    public function reorder(string $table, mixed $id, mixed $previousId, mixed $groupId = null, mixed $destinationId = null): void
    {
        app(\App\Services\Products\Admin\ProductGroupWriter::class)->reorder($table, $id, $previousId, $groupId, $destinationId);
    }

    public function saveProductGroup(array $param, array $lang): array
    {
        return app(\App\Services\Products\Admin\ProductGroupWriter::class)->saveProductGroup($param, $lang);
    }

    public function saveProductFirstGroup(array $param): array
    {
        return app(\App\Services\Products\Admin\ProductGroupWriter::class)->saveProductFirstGroup($param);
    }

    public function create(array $param, string $domain, string $logFormat): array
    {
        return app(\App\Services\Products\Admin\ProductLifecycle::class)->create($param, $domain, $logFormat);
    }

    public function deleteGroup(mixed $id, string $logFormat): array
    {
        return app(\App\Services\Products\Admin\ProductGroupWriter::class)->deleteGroup($id, $logFormat);
    }

    public function deleteFirstGroup(mixed $id): array
    {
        return app(\App\Services\Products\Admin\ProductGroupWriter::class)->deleteFirstGroup($id);
    }

    public function duplicate(mixed $existingproduct, mixed $newproductname, string $logFormat): array
    {
        return app(\App\Services\Products\Admin\ProductDuplicator::class)->duplicate($existingproduct, $newproductname, $logFormat);
    }

    public function editStock(array $param): array
    {
        return app(\App\Services\Products\Admin\ProductLifecycle::class)->editStock($param);
    }

    public function delCustomField(mixed $id): array
    {
        return app(\App\Services\Products\Admin\ProductLifecycle::class)->delCustomField($id);
    }

    public function manageDownloads(array $param): ?array
    {
        return app(\App\Services\Products\Admin\ProductDownloads::class)->manageDownloads($param);
    }

    public function addDownloadCategory(array $param): array
    {
        return app(\App\Services\Products\Admin\ProductDownloads::class)->addDownloadCategory($param);
    }

    public function addDownloadFile(array $param): array
    {
        return app(\App\Services\Products\Admin\ProductDownloads::class)->addDownloadFile($param);
    }

    public function addDiscountGroup(array $param, string $logFormat): array
    {
        return app(\App\Services\Products\Admin\ProductDiscountWriter::class)->addDiscountGroup($param, $logFormat);
    }

    public function editDiscountGroup(array $param, string $logFormat): array
    {
        return app(\App\Services\Products\Admin\ProductDiscountWriter::class)->editDiscountGroup($param, $logFormat);
    }

    public function deleteDiscountGroup(int $id, string $logFormat): array
    {
        return app(\App\Services\Products\Admin\ProductDiscountWriter::class)->deleteDiscountGroup($id, $logFormat);
    }

    public function editDiscount(array $param, array $lang): array
    {
        return app(\App\Services\Products\Admin\ProductDiscountWriter::class)->editDiscount($param, $lang);
    }

    public function syncProductInfo(array $param): array
    {
        return app(\App\Services\Products\Admin\ProductSupplierSync::class)->syncProductInfo($param);
    }

    public function setProToNav(array $param, int $id): mixed
    {
        return app(\App\Services\Products\Admin\ProductLifecycle::class)->setProToNav($param, $id);
    }

    public function delete(int $id): array
    {
        return app(\App\Services\Products\Admin\ProductLifecycle::class)->delete($id);
    }
}
