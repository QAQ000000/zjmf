<?php

namespace App\Services\Admin;

use App\Services\Logic\ContractSigning;
use App\Support\ThinkDbBridge;

final class AdminContractSigning
{
	public function sign(array $param): array
	{
		$id = (int) ($param["id"] ?? 0);
		$source = $param["sign"] ?? "";
		if (!is_string($source)) {
			return ["status" => 400, "msg" => "签名失败"];
		}
		$error = app(ContractSigning::class)->generate(
			$id,
			null,
			($param["type"] ?? "") === "I",
			trim($source),
			fn (array $contract, string $path) => $this->writeContractPdf($contract, $path, trim($param["content"] ?? "")),
			requireSignature: false,
		);
		if ($error !== null) {
			return ["status" => 400, "msg" => $error];
		}
		return ["status" => 200, "msg" => "签订成功"];
	}

	private function writeContractPdf(array $contract_pdf, string $pdf_path, string $content): ?string
	{
		$contract = \App\Support\ThinkDbBridge::name("contract")->where("id", $contract_pdf["contract_id"])->find();
		if (!$contract) {
			return "合同模板不存在";
		}
		$info["user"] = ThinkDbBridge::name("clients")->where("id", $contract_pdf["uid"])->value("username") ?? "";
		$info["title"] = $contract["name"];
		$info["subject"] = "";
		$info["keywords"] = "";
		$info["content"] = $content;
		$info["HT"] = true;
		$info["path"] = $pdf_path;
		$pdf = new \app\common\logic\Pdf();
		$pdf->createPDF($info);
		return null;
	}
}
