<?php

namespace Drupal\sisal_cleanusers\Commands;

use Drupal\user\Entity\User;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for user cleanup.
 */
class CleanUsers extends DrushCommands {

  /**
   * Delete users in batch.
   *
   * @command user:cleanup
   * @aliases uc
   */
  public function cleanupUsers() {
    $query = \Drupal::entityQuery('user')
      ->condition('field_first_name', '%dating%', 'LIKE')
      ->accessCheck(FALSE);

    $uids = $query->execute();
    if (empty($uids)) {
      $this->output()->writeln('No users found to delete.');
      return;
    }

    $this->output()->writeln(sprintf('Deleting %d users.', count($uids)));

    $batch = [
      'title' => t('Deleting users...'),
      'operations' => [],
      'finished' => '\Drupal\sisal_cleanusers\Commands\CleanUsers::batchFinished',
    ];

    $chunks = array_chunk($uids, 50);
    foreach ($chunks as $chunk) {
      $batch['operations'][] = [
        '\Drupal\sisal_cleanusers\Commands\CleanUsers::batchProcess',
        [$chunk],
      ];
    }

    batch_set($batch);
    drush_backend_batch_process();
  }

  /**
   * Batch process callback.
   */
  public static function batchProcess($uids, &$context) {
    if (!isset($context['results']['deleted'])) {
      $context['results']['deleted'] = 0;
    }

    $users = User::loadMultiple($uids);
    foreach ($users as $user) {
      try {
        $user->delete();
        $context['results']['deleted']++;
      } catch (\Exception $e) {
        \Drupal::logger('sisal_cleanusers')->error('Failed to delete user @uid: @message', [
          '@uid' => $user->id(),
          '@message' => $e->getMessage(),
        ]);
      }
    }

    $context['message'] = t('Deleted @count users...', ['@count' => $context['results']['deleted']]);
  }

  /**
   * Batch finished callback.
   */
  public static function batchFinished($success, $results, $operations) {
    if ($success) {
      $message = t('Deleted @count users.', ['@count' => $results['deleted']]);
      \Drupal::messenger()->addStatus($message);
      \Drupal::logger('sisal_cleanusers')->notice($message);
    }
    else {
      \Drupal::messenger()->addError(t('Finished with errors.'));
    }
  }

}