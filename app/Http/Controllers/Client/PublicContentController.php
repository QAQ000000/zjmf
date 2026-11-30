<?php

namespace App\Http\Controllers\Client;

use App\Services\Client\PublicContentReadModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PublicContentController
{
    public function __construct(private PublicContentReadModel $content) {}

    public function news(Request $request): JsonResponse
    {
        return $this->respond($this->content->news($request));
    }

    public function newsArticle(Request $request, int $id): JsonResponse
    {
        return $this->respond($this->content->news($request, $id));
    }

    public function knowledgebase(Request $request): JsonResponse
    {
        return $this->respond($this->content->knowledgebase($request));
    }

    public function knowledgebaseArticle(Request $request, int $id): JsonResponse
    {
        return $this->respond($this->content->knowledgebase($request, $id));
    }

    public function downloads(Request $request): JsonResponse
    {
        return $this->respond($this->content->downloads($request));
    }

    private function respond(?array $data): JsonResponse
    {
        return $data === null
            ? response()->json(['status' => 404, 'msg' => '内容不存在或无权查看'], 404)
            : response()->json(['status' => 200, 'data' => $data]);
    }
}
