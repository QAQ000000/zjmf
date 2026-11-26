<?php

namespace think\paginator\driver;

class Bootstrap
{
    protected array $items = [];
    protected int $listRows = 10;
    protected int $currentPage = 1;
    protected int $total = 0;

    public function __construct(array $items = [], int $listRows = 10, int $currentPage = 1, int $total = 0)
    {
        $this->items = $items;
        $this->listRows = max(1, $listRows);
        $this->currentPage = max(1, $currentPage);
        $this->total = max(0, $total);
    }

    public static function make(mixed $items = [], int $listRows = 10, int $currentPage = 1, ?int $total = null, bool $simple = false, array $options = []): static
    {
        return new static(is_array($items) ? $items : [], $listRows, $currentPage, (int) ($total ?? 0));
    }

    public function render(): string
    {
        $lastPage = max(1, (int) ceil($this->total / $this->listRows));
        if ($lastPage <= 1) {
            return '';
        }
        return '<ul class="pagination"><li class="page-item active"><a class="page-link" href="#">' . $this->currentPage . '</a></li></ul>';
    }
}
