<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Platform\Mailer;
use Rovexo\CbxSymfony\Log\CbxLog;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * CBX's mails go out through the application's mailer (symfony/mailer, MAILER_DSN): the same transport, the same
 * queue where the application sends through Messenger, the same listeners.
 *
 * Without symfony/mailer in the application no mail is sent, and CBX is told so.
 */
class SymfonyMailer implements Mailer
{
    /**
     * @param SymfonyServices $symfony For the application's mailer, where it has one
     */
    public function __construct(protected HostConfig $config, protected SymfonyServices $symfony, protected CbxLog $log)
    {
    }

    public function getMailerFromName(): string
    {
        return ($this->config->mailFromName !== '') ? $this->config->mailFromName : $this->config->siteName;
    }

    public function getMailerFromEmail(): string
    {
        return $this->config->mailFromAddress;
    }

    public function sendEmail(
        string $from,
        string $fromName,
        string|array $recipient,
        string $subject,
        string $body,
        bool $isHtml = false,
        string|array|null $cc = null,
        string|array|null $bcc = null,
        string|array|null $attachmentPath = null,
    ): bool {
        if (!$this->symfony->has('mailer') || !\class_exists(Email::class)) {
            return false;
        }

        try {
            $mail = (new Email())->from(new Address($from, $fromName))->subject($subject);

            foreach ($this->toList($recipient) as $address) {
                $mail->addTo($address);
            }

            foreach ($this->toList($cc) as $address) {
                $mail->addCc($address);
            }

            foreach ($this->toList($bcc) as $address) {
                $mail->addBcc($address);
            }

            $isHtml ? $mail->html($body) : $mail->text($body);

            foreach ($this->toList($attachmentPath) as $path) {
                if (\is_file($path)) {
                    $mail->attachFromPath($path);
                }
            }

            $mailer = $this->symfony->get('mailer');

            if (!$mailer instanceof MailerInterface) {
                throw new \LogicException("The application's mailer is not a mailer of symfony/mailer.");
            }

            $mailer->send($mail);
        } catch (\Throwable $problem) {
            // CBX writes into its own log that the mail did not go out; here the reason is kept for the application's
            $this->log->error('A mail of CBX was not sent: ' . $problem->getMessage(), ['exception' => $problem]);

            return false;
        }

        return true;
    }

    /**
     * @param string|list<string>|null $values
     * @return list<string>
     */
    protected function toList(string|array|null $values): array
    {
        return \array_values(\array_filter(\array_map(trim(...), (array) ($values ?? [])), static fn (string $value): bool => $value !== ''));
    }
}
