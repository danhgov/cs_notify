<?php

namespace Drupal\cs_notify\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configure CS Notify settings.
 */
class SettingsForm extends ConfigFormBase {

  const MAIL_PLUGIN_ID = 'cs_notify_mail';

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return [
      'cs_notify.settings',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'cs_notify_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {

    $config = $this->config('cs_notify.settings');

    $form['environment'] = [
      '#type' => 'radios',
      '#title' => $this->t('Environment'),
      '#default_value' => $config->get('environment') ?? 'test',
      '#options' => [
        'test' => $this->t('Test  <br/><small>(uses https://test.notify.digital.gov.bc.ca/)</small>'),
        'prod' => $this->t('Production <br/><small>(uses https://notify.digital.gov.bc.ca/)</small>'),
      ],
    ];

    $form['api_key'] = [
      '#type' => 'textfield',
      '#title' => $this->t('API Key'),
      '#description' => $this->t('You need a different key for test vs production environments. Get the appropriate one from:<ul> 
          <li>https://test.notify.digital.gov.bc.ca/settings, or </li>
          <li>https://notify.digital.gov.bc.ca/settings</li>
          </ul>'),
      '#default_value' => $config->get('api_key'),
    ];

    // $this->config() applies settings.php overrides; getEditable() does not.
    // The checkbox must reflect what is actually stored, so that an override
    // (e.g. a hard-coded SMTP mail-backend) can't make a saved value look unsaved.
    $stored_mail_backend = $this->configFactory->getEditable('system.mail')->get('interface.default');
    $effective_mail_backend = $this->config('system.mail')->get('interface.default');
    if ($stored_mail_backend !== $effective_mail_backend) {
      $this->messenger()->addWarning($this->t(
        'The default mail-backend is overridden in settings.php (currently %effective), so the setting below has no effect until that override is removed.',
        ['%effective' => $effective_mail_backend]
      ));
    }
    $form['use_as_mail_backend'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Send all Drupal site email through Notify'),
      '#description' => $this->t("Makes Notify the mail backend for every module that sends mail (password resets, contact forms, webforms, and so on) instead of PHP mail or SMTP. Messages are queued, so they are sent when the queues below are processed. Notify has no Reply-To support, so Reply-To headers are dropped, and attachments are not supported."),
      '#default_value' => $stored_mail_backend === self::MAIL_PLUGIN_ID,
    ];

    $form['timeout'] = [
      '#type' => 'number',
      '#title' => $this->t('Request timeout'),
      '#description' => $this->t('HTTP timeout in seconds.'),
      '#default_value' => $config->get('timeout') ?? 30,
      '#min' => 1,
      '#required' => TRUE,
    ];

    $form['process_notify_queues_during_cron'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Process Notify queues using Drupal cron'),
      '#description' => $this->t("<ul>
        <li>Leave this enabled on a 'normal' Drupal site, to have Notify queues  processed by Drupal's <em>cron</em>. 
        The more frequently cron runs, the more quickly queued emails will be sent.</li>
        
        <li>If you run '<code>drush queue:run</code>' in your own process (such as we do on Openshift in BC Gov's 'Basebuild'),
        then disable this setting to avoid duplicate processing of the Notify queues.</li>
      "),
      '#default_value' => $config->get('process_notify_queues_during_cron') ?? TRUE,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {

    $cs_notify_settings = $this->configFactory->getEditable('cs_notify.settings');
    $cs_notify_settings
      ->set('environment',   $form_state->getValue('environment'))
      ->set('api_key',       $form_state->getValue('api_key'))
      ->set('timeout', (int) $form_state->getValue('timeout'))
      ->set('process_notify_queues_during_cron',
                      (bool) $form_state->getValue('process_notify_queues_during_cron'));

    $system_mail_config = $this->configFactory->getEditable('system.mail');
    $current_mail_backend = $system_mail_config->get('interface.default');
    $use_notify = (bool) $form_state->getValue('use_as_mail_backend');

    if ($use_notify && $current_mail_backend !== self::MAIL_PLUGIN_ID) {
      // cs_notify was requested, but is not currently the mail backend.
      //   Remember what was there, so unticking the box can put it back,
      //   and then switch to cs_notify.
      $cs_notify_settings->set('previous_mail_backend', $current_mail_backend);
      $system_mail_config->set('interface.default', self::MAIL_PLUGIN_ID);
    }
    elseif (!$use_notify && $current_mail_backend === self::MAIL_PLUGIN_ID) {
      // cs_notify was the mail backend, but is no longer requested. 
      //   Switch back to what was there before.
      $system_mail_config->set('interface.default', $cs_notify_settings->get('previous_mail_backend') ?: 'php_mail');
      $cs_notify_settings->set('previous_mail_backend', NULL);
    }
    
    $cs_notify_settings->save();
    $system_mail_config->save();

    parent::submitForm($form, $form_state);
  }

}