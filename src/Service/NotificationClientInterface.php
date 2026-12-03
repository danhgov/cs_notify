<?php

namespace Drupal\cs_notify\Service;


interface NotificationClientInterface {

  /**
   * Add an email to a Drupal Queue, to be sent later via the Notify API.
   */
  public function sendEmailQueued(
    array    $addresses,   // array of strings, e.g. ['addr1@test.com', 'addr2@other.com'] 
                           //   or [ to => [...], cc => [...], bcc => [...], from => 'sender@test.com' ]
    string   $subject, 
    string   $body,
    string   $body_type = 'html', // 'text', 'html' or 'markdown'. See https://notify.digital.gov.bc.ca/api/docs
  );

}