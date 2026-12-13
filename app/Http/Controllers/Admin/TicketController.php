<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\TicketAttachmentRequest;
use App\Http\Requests\Admin\TicketStoreRequest;
use App\Services\Tickets\Admin as AdminTickets;

/**
 * @title 后台工单
 * @description 接口说明
 */
class TicketController extends GetUserController
{
    private function ticketContext(): AdminTickets\TicketContext
    {
        return new AdminTickets\TicketContext(
            $this->lang ?? [],
            fn () => $this->requestBody(),
            fn (int $uid) => $this->mayAccessClientId($uid),
            fn ($attachments) => $this->deleteAttachments($attachments),
            fn (...$arguments) => active_log(...$arguments),
            fn (...$arguments) => pushTicketReply(...$arguments),
            fn (...$arguments) => asyncCurlMulti(...$arguments),
            fn (...$arguments) => check_type_is_use(...$arguments),
        );
    }

	private function requestBody(): array
	{
		$request = request();
		$body = $request->request->all();

		return $body === [] && $request->isJson() ? $request->json()->all() : $body;
	}

	/** @see AdminTickets\TicketCreation::createPage() */
	public function createPage()
	{
		return (new AdminTickets\TicketCreation($this->ticketContext()))->createPage();
	}
	/** @see AdminTickets\TicketCreation::add() */
	public function add(TicketStoreRequest $request)
	{
		return (new AdminTickets\TicketCreation($this->ticketContext()))->add($request);
	}
	/** @see AdminTickets\TicketListing::getList() */
	public function getList(?\think\Request $request = null)
	{
		return (new AdminTickets\TicketListing($this->ticketContext()))->getList($request ?? $this->request);
	}
	/** @see AdminTickets\TicketListing::getClientTicketPage() */
	public function getClientTicketPage()
	{
		return (new AdminTickets\TicketListing($this->ticketContext()))->getClientTicketPage();
	}



	/** @see AdminTickets\TicketReplies::reply() */
	public function reply()
	{
		return (new AdminTickets\TicketReplies($this->ticketContext()))->reply();
	}
	/** @see AdminTickets\TicketReplies::saveReply() */
	public function saveReply()
	{
		return (new AdminTickets\TicketReplies($this->ticketContext()))->saveReply();
	}
	/** @see AdminTickets\TicketLifecycle::mergeTicket() */
	public function mergeTicket()
	{
		return (new AdminTickets\TicketLifecycle($this->ticketContext()))->mergeTicket();
	}
	/** @see AdminTickets\TicketLifecycle::closeTicket() */
	public function closeTicket()
	{
		return (new AdminTickets\TicketLifecycle($this->ticketContext()))->closeTicket();
	}
	/** @see AdminTickets\TicketLifecycle::deleteTicket() */
	public function deleteTicket()
	{
		return (new AdminTickets\TicketLifecycle($this->ticketContext()))->deleteTicket();
	}
	/** @see AdminTickets\TicketNotes::addNote() */
	public function addNote()
	{
		return (new AdminTickets\TicketNotes($this->ticketContext()))->addNote();
	}
	/** @see AdminTickets\TicketNotes::deleteNote() */
	public function deleteNote()
	{
		return (new AdminTickets\TicketNotes($this->ticketContext()))->deleteNote();
	}
	/** @see AdminTickets\TicketReplies::deleteReply() */
	public function deleteReply()
	{
		return (new AdminTickets\TicketReplies($this->ticketContext()))->deleteReply();
	}
	/** @see AdminTickets\TicketAttachments::deleteAttachment() */
	public function deleteAttachment(TicketAttachmentRequest $request)
	{
		return (new AdminTickets\TicketAttachments($this->ticketContext()))->deleteAttachment($request);
	}
	/** @see AdminTickets\TicketAttachments::downloadAttachment() */
	public function downloadAttachment(TicketAttachmentRequest $request)
	{
		return (new AdminTickets\TicketAttachments($this->ticketContext()))->downloadAttachment($request);
	}
	/** @see AdminTickets\TicketDetail::ticketDetail() */
	public function ticketDetail($id = 0)
	{
		return (new AdminTickets\TicketDetail())->ticketDetail($id);
	}
	/** @see AdminTickets\ClientHostLookup::getTicketDetailHost() */
	public function getTicketDetailHost()
	{
		return (new AdminTickets\ClientHostLookup($this->ticketContext()))->getTicketDetailHost();
	}
	/** @see AdminTickets\TicketEditor::saveTicket() */
	public function saveTicket()
	{
		return (new AdminTickets\TicketEditor($this->ticketContext()))->saveTicket();
	}
	protected function uploadAttachments()
	{
		$data = [];
		$files = request()->file("attachment");
		$files = is_array($files) ? $files : ($files ? [$files] : []);
		foreach ($files as $file) {
			$info = $file->rule(function () {
				return mt_rand(1000, 9999) . "_" . md5(microtime(true));
			})->move(TICKET_DOWN_PATH);
			if ($info) {
				$data[] = $info->getFilename();
			} else {
				foreach ($data as $val) {
					@unlink(TICKET_DOWN_PATH . $val);
				}
				$result["status"] = 406;
				$result["msg"] = $file->getError();
				return $result;
			}
		}
		$result["status"] = 200;
		$result["data"] = $data;
		return $result;
	}
	protected function deleteAttachments($attachment = [])
	{
		if (is_string($attachment) && !empty($attachment)) {
			$r = @unlink(TICKET_DOWN_PATH . $attachment);
		} else {
			if (is_array($attachment)) {
				foreach ($attachment as $v) {
					if (!empty($v)) {
						@unlink(TICKET_DOWN_PATH . $v);
					}
				}
			}
		}
	}
	protected function formatAttachments($attachment = [])
	{
		$res = [];
		foreach ($attachment as $v) {
			$doc = substr($v, -4);
			if (in_array($doc, [".jpg", ".gif", ".png", "jpeg"])) {
				$img = base64EncodeImage(TICKET_DOWN_PATH . $v);
			} else {
				$img = "";
			}
			$res[] = ["name" => $v, "img" => $img];
		}
		return $res;
	}
	/** @see AdminTickets\TicketStatistics::ticketStatistics() */
	public function ticketStatistics(?\think\Request $request = null)
	{
		return (new AdminTickets\TicketStatistics())->ticketStatistics($request ?? $this->request);
	}
	/** @see AdminTickets\TicketAssignments::ticketReceive() */
	public function ticketReceive()
	{
		return (new AdminTickets\TicketAssignments($this->ticketContext()))->ticketReceive();
	}
	/** @see AdminTickets\TicketAssignments::ticketTransferList() */
	public function ticketTransferList()
	{
		return (new AdminTickets\TicketAssignments($this->ticketContext()))->ticketTransferList();
	}
	/** @see AdminTickets\TicketAssignments::ticketTransfer() */
	public function ticketTransfer()
	{
		return (new AdminTickets\TicketAssignments($this->ticketContext()))->ticketTransfer();
	}
}
