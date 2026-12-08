<?php

namespace Tests\Feature;

use App\Services\Logic\Email;
use PHPMailer\PHPMailer\PHPMailer;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class PhpMailerUpgradeCompatibilityTest extends TestCase
{
    public function test_existing_smtp_driver_sends_unicode_mail_to_a_local_authenticated_sink(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'zjmf-smtp-');
        $server = new Process([PHP_BINARY, '-d', 'disable_functions=', base_path('tests/Fixtures/smtp_capture.php'), $path]);
        $server->setTimeout(20);
        $server->start();
        try {
            $this->assertTrue($server->waitUntil(static fn ($type, $output) => $type === Process::OUT && str_contains($output, "\n")));
            $port = json_decode(trim($server->getOutput()), true, flags: JSON_THROW_ON_ERROR)['port'];
            require_once public_path('plugins/mail/smtp/SmtpPlugin.php');
            $driver = (new \ReflectionClass(\mail\smtp\SmtpPlugin::class))->newInstanceWithoutConstructor();
            $result = $driver->send(['email' => 'recipient@example.test', 'subject' => '账单到账通知 20.66',
                'content' => '<p>账单已付款 20.66</p>', 'attachments' => '', 'config' => [
                    'host' => '127.0.0.1', 'port' => $port, 'smtpsecure' => '', 'charset' => 'UTF-8',
                    'username' => 'fixture', 'password' => 'synthetic-mail-password',
                    'fromname' => '测试云', 'systememail' => 'sender@example.test',
                ]]);
            $this->assertSame(['status' => 'success'], $result);
            $this->assertSame(0, $server->wait(), $server->getErrorOutput());
            $capture = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            $this->assertTrue($capture['authenticated']);
            $this->assertSame(['RCPT TO:<recipient@example.test>'], $capture['recipients']);
            $this->assertStringContainsString('账单已付款 20.66', quoted_printable_decode($capture['message']));
            $this->assertStringContainsString('Content-Type: text/html; charset=UTF-8', $capture['message']);
        } finally {
            if ($server->isRunning()) $server->stop();
            unlink($path);
        }
    }

    public function test_email_service_keeps_html_text_and_unicode_attachment_mime_support(): void
    {
        $this->assertTrue(version_compare(PHPMailer::VERSION, '7.4.0', '>='));
        $mail = (new Email())->mail;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom('sender@example.test', '测试云');
        $mail->addAddress('recipient@example.test');
        $mail->isHTML(true);
        $mail->Subject = '产品到期提醒';
        $mail->Body = '<p>机器一、机器二</p>';
        $mail->AltBody = '机器一、机器二';
        $mail->addStringAttachment('Synthetic attachment', '账单.txt');
        $this->assertTrue($mail->preSend());
        $mime = $mail->getSentMIMEMessage();
        $this->assertStringContainsString('multipart/mixed', $mime);
        $this->assertStringContainsString('multipart/alternative', $mime);
        $this->assertStringContainsString(base64_encode('Synthetic attachment'), $mime);
        $this->assertStringContainsString('Content-Disposition: attachment;', $mime);
        $mail->clearAllRecipients();
        $mail->clearAttachments();
        $this->assertSame([], $mail->getToAddresses());
        $this->assertSame([], $mail->getAttachments());
    }
}
