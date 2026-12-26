<?php

return [
    'action_done' => '":action" done.',
    'action_failed' => 'Could not run ":action". Please try again or contact an administrator.',
    'bulk_done' => '":action": :done succeeded, :failed failed.',
    'cache_cleared' => 'Cache cleared. Pages and data are rebuilt on their next view.',
    'cache_shares_redis_database' => 'Cannot clear: the cache store shares a Redis database with sessions/queue. Set a separate REDIS_CACHE_DB (docs/18-operations/production.md).',
    'cache_shares_durable_store' => 'Cannot clear: the default cache store is the durable store (CACHE_DURABLE_STORE) — clearing would delete tokens and import previews.',
    'operations_done' => 'Finished: :tasks.',
    'operations_failed' => 'Failed: :tasks — see the task history.',
    'operations_queued' => ':count task(s) running in the background; results appear on this page when they finish.',
    'operations_skipped' => 'Skipped (queued, running or not runnable manually): :tasks.',
    'operations_nothing_run' => 'Nothing was run: :tasks are queued, running or cannot be run manually.',
    'failed_jobs_retried' => ':count jobs queued to run again. Jobs that still fail will show up here again.',
    'failed_jobs_none_retried' => 'No jobs were retried: someone else already handled them, or they cannot be retried.',
    'failed_jobs_dismissed' => ':count jobs removed from the list.',
];
