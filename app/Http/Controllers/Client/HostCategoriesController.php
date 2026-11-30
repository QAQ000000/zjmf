<?php

namespace App\Http\Controllers\Client;

use App\Services\Client\HostCategoryManager;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HostCategoriesController
{
    public function __construct(private HostCategoryManager $categories) {}

    public function index(Request $request): JsonResponse
    {
        $data = $this->validate($request, ['host_id' => 'sometimes|integer|min:1']);

        return $this->ok($this->categories->listing($this->uid($request), (int) ($data['host_id'] ?? 0)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validate($request, ['cate_id' => 'sometimes|integer|min:0', 'cate_name' => 'required|string|max:255']);
        $id = $this->categories->save($this->uid($request), (int) ($data['cate_id'] ?? 0), trim($data['cate_name']));

        return $this->ok(['cate_id' => $id]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $this->validate($request, ['cate_id' => 'required|integer|min:1']);
        $this->categories->destroy($this->uid($request), (int) $data['cate_id']);

        return $this->ok();
    }

    public function transfer(Request $request): JsonResponse
    {
        $data = $this->validate($request, ['host_id' => 'required|integer|min:1', 'cate_id' => 'required|integer|min:0']);
        $this->categories->transfer($this->uid($request), (int) $data['host_id'], (int) $data['cate_id']);

        return $this->ok(['cate_id' => (int) $data['cate_id']]);
    }

    private function validate(Request $request, array $rules): array
    {
        $validator = validator($request->all(), $rules);
        if ($validator->fails()) {
            throw new HttpResponseException(response()->json(['status' => 400, 'msg' => $validator->errors()->first()], 400));
        }

        return $validator->validated();
    }

    private function uid(Request $request): int
    {
        return (int) $request->attributes->get('uid');
    }

    private function ok(array $data = []): JsonResponse
    {
        return response()->json(['status' => 200, 'msg' => '操作成功', 'data' => $data]);
    }
}
