<?php

namespace Drupal\cs_notify\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\State\StateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure CS Notify settings.
 */
class SettingsForm extends ConfigFormBase {

  const MAIL_PLUGIN_ID = 'cs_notify_mail';

  protected StateInterface $state;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    $instance = parent::create($container);
    $instance->state = $container->get('state');
    return $instance;
  }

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

    $form['use_as_mail_backend'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Send all Drupal site email through Notify'),
      '#description' => $this->t("Makes Notify the mail backend for every module that sends mail (password resets, contact forms, webforms, and so on) instead of PHP mail or SMTP. Messages are queued, so they are sent when the queues below are processed. Notify has no Reply-To support, so Reply-To headers are dropped, and attachments are not supported."),
      '#default_value' => $this->config('system.mail')->get('interface.default') === self::MAIL_PLUGIN_ID,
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

    $this->configFactory
      ->getEditable('cs_notify.settings')
      ->set('environment',   $form_state->getValue('environment'))
      ->set('api_key',       $form_state->getValue('api_key'))
      ->set('timeout', (int) $form_state->getValue('timeout'))
      ->set('process_notify_queues_during_cron',
                      (bool) $form_state->getValue('process_notify_queues_during_cron'))
      ->save();

    // Select (or de-select) this module as the site's mail backend.
    $mail_config = $this->configFactory->getEditable('system.mail');
    $current = $mail_config->get('interface.default');
    $use_notify = (bool) $form_state->getValue('use_as_mail_backend');

    if ($use_notify && $current !== self::MAIL_PLUGIN_ID) {
      // Remember what was there, so unticking the box can put it back.
      $this->state->set('cs_notify.previous_mail_backend', $current);
      $mail_config->set('interface.default', self::MAIL_PLUGIN_ID)->save();
    }
    elseif (!$use_notify && $current === self::MAIL_PLUGIN_ID) {
      $mail_config->set('interface.default', $this->state->get('cs_notify.previous_mail_backend', 'php_mail'))->save();
      $this->state->delete('cs_notify.previous_mail_backend');
    }

    parent::submitForm($form, $form_state);
  }

}