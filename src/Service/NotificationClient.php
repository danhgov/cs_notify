<?php

namespace Drupal\cs_notify\Service;

use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Queue\QueueFactory;
use Psr\Log\LoggerInterface;

class NotificationClient implements NotificationClientInterface {

  /**
   * Logger channel.
   */
  protected LoggerInterface $logger;

  public function __construct(
    protected QueueFactory $queueFactory,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    $this->logger = $loggerFactory->get('cs_notify');
  }

  /**
   * Queue up an email to be processed/sent later (by cron).
   *
   * The actual hand-off to the Notify API happens in
   * \Drupal\cs_notify\Plugin\QueueWorker\NotificationHandOffQueueWorker::processItem().
   */
  public function sendEmailQueued(array $addresses, string $subject, string $email_body, string $body_type = 'html') : void {

    $this->ensureAddressesArrayIsValid($addresses);

    $item_id = $this->queueFactory
      ->get('cs_notify_email_to_hand_off')
      ->createItem([
        'addresses' => $addresses,
        'subject' => $subject,
        'body' => $email_body,
        'body_type' => $body_type,
      ]);

    $the_thing = 'email to send to addresses: ' . print_r($addresses, TRUE);
    if ($item_id !== FALSE) {
      # Success!
      $this->logger->info("Queued up $the_thing."); 
    }
    else {
      throw new \Exception("Failed to queue up $the_thing.");
    }
  }

  /**
   * Get the Notify API URL based on the environment setting.
   */
  public function getApiUrl(string $environment): string {
    return $environment === 'prod'
      ? 'https://notify.digital.gov.bc.ca'
      : 'https://test.notify.digital.gov.bc.ca';
  }
  

  /**
   * Validate the structure of the addresses array.
   * 
   * @param array $addresses
   *   The addresses array to validate.
   *
   * @throws \InvalidArgumentException
   *   Thrown if the addresses array is not valid.
   */
  public function ensureAddressesArrayIsValid(array $addresses): void {
    if (array_keys($addresses) === range(0, count($addresses) - 1)) {
      // It's a flat array of email addresses, treat them as "to" addresses.
      return;
    }

    // Ensure 'to' exists and is an array.
    if (!isset($addresses['to']) || !is_array($addresses['to'])) {
      throw new \InvalidArgumentException('The "to" key must exist and be an array.');
    }

    // Ensure 'cc' and 'bcc', if provided, are arrays.
    foreach (['cc', 'bcc'] as $key) {
      if (isset($addresses[$key]) && !is_array($addresses[$key])) {
        throw new \InvalidArgumentException("The \"$key\" key must be an array if provided.");
      }
    }

    // Ensure 'from', if provided, is a single valid email address.
    if (isset($addresses['from']) && (!is_string($addresses['from']) || !filter_var($addresses['from'], FILTER_VALIDATE_EMAIL))) {
      throw new \InvalidArgumentException('The "from" key must be a single, valid email address if provided.');
    }

    // Ensure no other keys are present.
    $allowed_keys = ['to', 'cc', 'bcc', 'from'];
    foreach ($addresses as $key => $value) {
      if (!in_array($key, $allowed_keys)) {
        throw new \InvalidArgumentException("Unexpected key \"$key\" in addresses array.");
      }
    }
  }

}