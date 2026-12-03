<?php

namespace Drupal\cs_notify\Plugin\Mail;

use Drupal\Component\Utility\EmailValidatorInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Mail\Attribute\Mail;
use Drupal\Core\Mail\MailFormatHelper;
use Drupal\Core\Mail\MailInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\cs_notify\Service\NotificationClientInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drupal mail backend that hands messages to the Connected Services Notify API.
 *
 * Select it with: drush cset system.mail interface.default cs_notify_mail
 * (or tick the box on the CS Notify settings form).
 *
 * Messages are not sent during the request. They are queued with
 * NotificationClient::sendEmailQueued(), exactly like direct callers of this
 * module, so mail() returning TRUE means "queued", not "delivered".
 *
 * The Notify API has no field for arbitrary headers. Only To, Cc, Bcc, subject,
 * body and body type are passed on. Reply-To and everything else is dropped.
 */
#[Mail(
  id: 'cs_notify_mail',
  label: new TranslatableMarkup('CS Notify (Connected Services)'),
  description: new TranslatableMarkup('Sends site email through the BC Connected Services Notify API.'),
)]
class NotifyMail implements MailInterface, ContainerFactoryPluginInterface {

  protected LoggerInterface $logger;

  public function __construct(
    protected NotificationClientInterface $notificationClient,
    protected EmailValidatorInterface $emailValidator,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    $this->logger = $loggerFactory->get('cs_notify');
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $container->get('cs_notify.client'),
      $container->get('email.validator'),
      $container->get('logger.factory'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * Joins the body lines into one string. HTML is kept as HTML when the
   * message declares Content-Type: text/html, otherwise it is reduced to plain
   * text (the same thing core's PhpMail backend does).
   */
  public function format(array $message) {
    $lines = is_array($message['body']) ? $message['body'] : [$message['body']];
    $body = implode("\n\n", array_map('strval', $lines));

    $message['body'] = $this->isHtml($message)
      ? $body
      : MailFormatHelper::htmlToText($body);

    return $message;
  }

  /**
   * {@inheritdoc}
   */
  public function mail(array $message) {
    $headers = [];
    foreach (($message['headers'] ?? []) as $name => $value) {
      $headers[strtolower($name)] = $value;
    }

    $to = $this->parseAddresses((string) ($message['to'] ?? ''));
    if (!$to) {
      $this->logger->error('Mail "@key" not queued: no valid recipient in "@to".', [
        '@key' => $message['id'] ?? 'unknown',
        '@to' => (string) ($message['to'] ?? ''),
      ]);
      return FALSE;
    }

    $cc = $this->parseAddresses((string) ($headers['cc'] ?? ''));
    $bcc = $this->parseAddresses((string) ($headers['bcc'] ?? ''));

    if (!empty($headers['reply-to'])) {
      $this->logger->warning('Mail "@key": Reply-To header dropped, because the Notify API has no equivalent. Replies will go to the Notify sender address.', [
        '@key' => $message['id'] ?? 'unknown',
      ]);
    }

    $subject = trim(preg_replace('/[\r\n]+/', ' ', (string) ($message['subject'] ?? '')));

    try {
      // Drupal's own From address is deliberately not passed on: it is normally
      // the site address, which Notify may reject. Notify uses the default
      // sender configured in its web UI.
      $addresses = ['to' => $to];
      if ($cc) {
        $addresses['cc'] = $cc;
      }
      if ($bcc) {
        $addresses['bcc'] = $bcc;
      }

      $this->notificationClient->sendEmailQueued(
        $addresses,
        $subject,
        (string) $message['body'],
        $this->isHtml($message) ? 'html' : 'text',
      );
    }
    catch (\Throwable $e) {
      $this->logger->error('Mail "@key" could not be queued: @message', [
        '@key' => $message['id'] ?? 'unknown',
        '@message' => $e->getMessage(),
      ]);
      return FALSE;
    }

    return TRUE;
  }

  /**
   * Does this message declare an HTML body?
   */
  protected function isHtml(array $message): bool {
    foreach (($message['headers'] ?? []) as $name => $value) {
      if (strtolower($name) === 'content-type') {
        return stripos((string) $value, 'text/html') !== FALSE;
      }
    }
    return FALSE;
  }

  /**
   * Turn an RFC 5322 style address list into an array of bare addresses.
   *
   * Handles "a@x.com, Bob <b@x.com>, "Doe, Jane" <j@x.com>". Display names are
   * discarded, because the Notify API only takes addresses. Invalid entries
   * are logged and skipped.
   *
   * @return string[]
   */
  protected function parseAddresses(string $list): array {
    $parts = [];
    $current = '';
    $in_quotes = FALSE;
    $in_angle = FALSE;
    $escaped = FALSE;

    // Splitting by byte is safe for UTF-8: the delimiters are all ASCII.
    foreach (str_split($list) as $char) {
      if ($escaped) {
        $escaped = FALSE;
      }
      elseif ($char === '\\' && $in_quotes) {
        $escaped = TRUE;
      }
      elseif ($char === '"' && !$in_angle) {
        $in_quotes = !$in_quotes;
      }
      elseif ($char === '<' && !$in_quotes) {
        $in_angle = TRUE;
      }
      elseif ($char === '>' && !$in_quotes) {
        $in_angle = FALSE;
      }
      elseif ($char === ',' && !$in_quotes && !$in_angle) {
        $parts[] = $current;
        $current = '';
        continue;
      }
      $current .= $char;
    }
    $parts[] = $current;

    $addresses = [];
    foreach ($parts as $part) {
      $part = trim($part);
      if ($part === '') {
        continue;
      }
      $address = preg_match('/<([^<>]*)>\s*$/', $part, $matches)
        ? trim($matches[1])
        : $part;

      if ($this->emailValidator->isValid($address)) {
        $addresses[] = $address;
      }
      else {
        $this->logger->warning('Skipped invalid email address "@address".', ['@address' => $address]);
      }
    }
    return $addresses;
  }

}
