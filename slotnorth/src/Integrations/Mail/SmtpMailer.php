<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Mail;

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;
use SlotNorth\Core\Config;
use SlotNorth\Integrations\SendException;

final class SmtpMailer implements Mailer
{
    private ?PHPMailer $mailer = null;

    public function __construct(private readonly Config $config)
    {
    }

    public function send(MailMessage $message): string
    {
        $mailer = $this->mailer ??= $this->connect();
        try {
            $mailer->clearAllRecipients();
            $mailer->setFrom($this->config->string('mail.from'), $message->fromName);
            $mailer->addAddress($message->to);
            $mailer->Subject = $message->subject;
            $mailer->isHTML(true);
            $mailer->Body = $message->html;
            $mailer->AltBody = $message->text;
            $mailer->send();

            return trim($mailer->getLastMessageID(), '<>');
        } catch (Exception) {
            $this->mailer = null;
            throw new SendException('smtp_failed');
        }
    }

    public function isSimulated(): bool
    {
        return false;
    }

    private function connect(): PHPMailer
    {
        $mailer = new PHPMailer(true);
        $mailer->isSMTP();
        $mailer->Host = $this->config->string('mail.host');
        $mailer->Port = (int) $this->config->string('mail.port');
        $mailer->SMTPAuth = true;
        $mailer->Username = $this->config->string('mail.user');
        $mailer->Password = $this->config->string('mail.password');
        $mailer->SMTPSecure = $mailer->Port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mailer->SMTPKeepAlive = true;
        $mailer->Timeout = 20;
        $mailer->CharSet = PHPMailer::CHARSET_UTF8;
        $mailer->XMailer = ' ';

        return $mailer;
    }
}
