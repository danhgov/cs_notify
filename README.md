# "Connected Services - Notify" service

Here in the BC Government, we have recently launched our own Notify service. The idea is to make it easy for all government apps to send emails or text messages.

This is a module for use with the [Drupal](https://www.drupal.org) content management system. You can use it on any Drupal site, though we like using it in conjunction with our ['Base build' project](https://github.com/bcgov-c/fin-basebuild), so that it can run on Openshift.

This module is open to the public, but the Notify API is not -- you'll need an API key to use it, and will need a BC gov employees' _IDIR_ account to get that.

The Notify API docs are here:
* https://notify.digital.gov.bc.ca/api/docs

So far, we only use `/api/v1/notifysimple`, aka "Send a notification".

## How to use it:

* Download and enable the module.
* Follow the CSTAR and Notify instructions to get set up with your account and get the api key.
* Configure the module at https://YOUR_WEBSITE.com/admin/config/system/cs-notify
* If you've injected our service into your code, then you can use this. We used HTML in this example:

```
    $this->notificationClient->sendEmailQueued(
      ['bob@test.com'], 
      'The subject of your HTML email', 
      "<h2>Important heading!</h2>
         <p>This is the body of your email.</p>
      ",
      'html'
    );
```
Otherwise, like this. We've used Markdown in this example
```
\Drupal::service('cs_notify.client')->sendEmailQueued(
      ['robert@test.com', 'sally@test.com', 'fred@test.com'], 
      'The subject of your Markdown email', 
"
# Important heading!
This is the body of your email.
",
      'markdown'
    );
```
An array of email addresses will all be sent in the "To:" field:
``` ['robert@test.com', 'sally@test.com', 'fred@test.com']```

If you want CC or BCC, wrap your `$addresses` array like this:
```
[
  'to' => ['robert@test.com', 'sally@test.com'],
  'cc' => ['fred@test.com'],
  'bcc' => ['secret1@test.com', 'secret2@test.com'],
]
```

To choose the sender, add a `'from'` key (a single address, not an array) to that same wrapped array, e.g. `'from' => 'noreply@gov.bc.ca'`. It is sent to Notify as `from_email`. If you leave it out, Notify uses the default sender set in its web UI.


## Using it as Drupal's mail backend

This module provides a Drupal mail plugin (`cs_notify_mail`). Once selected, _any_ module that sends mail with Drupal's mail API (password resets, contact forms, webforms, etc.) sends it through Notify instead of PHP mail or SMTP. Those modules need no changes.

To select it, either:
* tick **Send all Drupal site email through Notify** on the settings form, or
* run `drush cset system.mail interface.default cs_notify_mail`.

To use it for just one module, set e.g. `interface.contact: cs_notify_mail` in the `system.mail` config instead of changing `default`. Unticking the box (or uninstalling the module) restores the previous backend.

Things to know:
* **Messages are queued, not sent immediately.** Drupal is told "success" once the message is in the queue. Delivery problems show up in the logs, not on the page. Make sure the queues are being processed (see below).
* **HTML or plain text.** A message with `Content-Type: text/html` is sent as `html`; anything else is sent as `text`. Markdown is only available through `sendEmailQueued()`.
* **To, Cc and Bcc are supported.** Display names (`Bob <bob@test.com>`) are dropped, because Notify only takes addresses. Invalid addresses are skipped and logged.
* **Reply-To is not supported by the Notify API.** The header is dropped, with a warning in the log. Contact-form style mail will have replies go to the Notify sender address.
* **From address.** Drupal's From address is _not_ passed on (it is normally the site address, which Notify may reject). Notify uses the default sender set in its web UI.
* Other headers and attachments are not supported.

## Under the hood

### How a send works
1. Your code will use the `sendEmailQueued()` method (or Drupal's mail API will call the `cs_notify_mail` plugin, which uses it), to _queue_ an email for sending.
1. The queue is processed "soon" (see below), and the email is handed off to the Notify API for sending. 
    *   It _still_ hasn't been actually sent yet. We add an entry to a _second_ queue, to check up on it later.
1. When the second queue is processed, we check back with the Notfy API, to say "has my message been delivered yet?". 
    * If it was delivered, we log that. 
    * If the delivery failed, we log that. 
    * If it hasn't been delivered yet, we leave it in the queue to check again, later.

### What you have to do

Drupal adds things to 'queues', to process later. "Later" only comes when you do the 'run queue' process. 
* This happens automatically each time that Drupal's 'cron' is run. But if cron is only running infrequently, then your emails will also only be delivered infrequently.
* If you want to run your own process to do this, you can do it by calling these two commands:
  * `drush queue:run cs_notify_email_to_hand_off`
  * `drush queue:run cs_notify_email_status_check`

  ... the more frequently you run those, the more frequently emails will get sent out.
  

## To do
* Add support for templates
* Add support for SMS

## Contact

This module was developed by Dan Howard, at Connected Services BC, initially 
for use with the [Ministry of Finance Data Catalogue](https://cat.data.fin.gov.bc.ca/). I very much welcome any 
feedback -- feature requests, bug fixes, or conversations about how this could be better.