---
title: Setting up queues and scheduled tasks on Laravel Cloud, end to end
slug: setting-up-queues-and-scheduled-tasks-on-laravel-cloud
category: Laravel Cloud
excerpt: How a production Laravel app runs 25 background processes, a managed queue and the scheduler on Laravel Cloud, and the deploy that killed our Tuesday payroll run.
---

*Laravel gave me Cloud credits for this post, but the views are my own.*

Most queue tutorials stop at `php artisan queue:work`. That's the easy part. The hard part shows up weeks later: a job that runs for twenty minutes, a deploy in the middle of it, and an email to HR saying payroll failed.

This post is about clauger.io, the internal platform I lead at Clauger, an industrial company in the US. It runs on <a href="https://cloud.laravel.com" rel="sponsored">Laravel Cloud</a> and does a lot of work in the background: payroll, accounts payable, construction cost reports, AI document reviews, syncing with Procore and Business Central. Here's how its queues and schedule are set up, what each choice is for, and what broke.

## What's actually running

The production environment has two compute pieces:

| Instance | Type | Size | What it does |
| --- | --- | --- | --- |
| App | app cluster | 1 vCPU, 4 GB | Web traffic, the scheduler, 25 background processes |
| default | managed queue | 256 MB, 0 to 3 workers | The `default` queue |

The managed queue handles everyday jobs: notifications, small syncs, anything that dispatches without naming a queue. Cloud scales its workers between zero and three based on what's waiting, so we pay for it only while it's busy. The App instance also keeps one worker of its own on that same `cloud` connection:

```text
php artisan queue:work cloud --queue=default --sleep=0 --quiet
```

Everything else gets a named queue and its own worker. A few of the 25:

```text
php artisan queue:work redis --queue=procore --tries=20 --timeout=650 ...
php artisan queue:work redis --queue=ap-invoices --tries=1 --timeout=600 ...
php artisan queue:work bulk --queue=ppa --tries=3 --timeout=1800 ...
php artisan queue:work bulk --queue=payroll --tries=1 --timeout=1300
php artisan nightwatch:agent
```

Why one queue per module instead of one big queue? Isolation. When the Procore API slows down, Procore jobs back up on the `procore` queue and nothing else notices. When an accountant uploads 300 invoices, payroll doesn't wait behind them.

I'll be honest about the cost of this: 25 long-running processes on one 1 vCPU instance is more than the [Cloud docs](https://laravel.com/cloud/docs/workers) recommend. They suggest a dedicated worker cluster for production background work, so jobs don't compete with web requests for CPU. Most of these workers sleep most of the day, so it holds up, but a worker cluster is the next move.

## Worker or custom? It matters

Cloud offers two kinds of background process. A **worker** builds the `queue:work` command for you from the connection, queue, tries and timeout you choose. A **custom** process runs exactly the command you type.

Worker processes add their own defaults. Every worker-type process above ends in `--backoff=30 --sleep=3 --rest=0 --quiet`, whether you wanted those or not. When I need exact control, for example a worker with `--memory=512` and no backoff, I use a custom process and write the whole command.

The trade-off: with a custom process, Cloud doesn't know the connection or queue. The API returns them as `null`. They live only inside the command string, so you check them by looking at the running process, not the dashboard. More on that below.

## The setting that bites: `retry_after` versus `--timeout`

This one cost us real jobs, so it gets its own section.

Every queue connection has a `retry_after`. If a job has been reserved for longer than that many seconds, Laravel assumes the worker died and hands the job to another worker. Meanwhile, the first worker might still be happily running it. Now it runs twice.

Our payroll build takes up to 20 minutes. Our regular `redis` connection retries after 700 seconds. So on that connection, payroll would be handed to a second worker about twelve minutes into every run.

The fix is a second connection that only differs in patience:

```php
// config/queue.php
'bulk' => [
    'driver' => 'redis',
    'connection' => 'default',
    'queue' => 'bulk-closure',
    'retry_after' => 3700, // longer than any job on this connection
],
```

One detail that isn't obvious: `retry_after` comes from the connection **the worker** runs, not the one the job was dispatched on. Dispatching onto `bulk` is only half the fix. The worker also has to run `queue:work bulk ...`. Point it at `redis` and it quietly uses that connection's 700 seconds.

And the rule we follow for every long job:

- The job's `$timeout` (1200 seconds for payroll) is how long it may run.
- The worker's `--timeout` (1300) is a bit higher, so the job times out cleanly before the worker kills it.
- The connection's `retry_after` (3700) is higher than both, so no job is ever handed out twice while it's still running.

```php
class BuildPayroll implements ShouldQueue
{
    public int $timeout = 1200; // below the bulk connection's 3700s retry_after

    public function __construct(public int $runId)
    {
        $this->onConnection('bulk');
        $this->onQueue((string) config('payroll.queue', 'payroll'));
    }
}
```

Get those three numbers in that order and long jobs stop doing strange things.

## Deploys restart your workers. Plan for it

Here's the Tuesday I mentioned. Payroll is scheduled every Tuesday at 9:00 Eastern. On December 8, several people pushed to `master` between 9:06 and 9:31. Every push is a deploy, and every deploy replaces the containers, workers included. That's by design: workers have to restart to pick up new code. But it killed the payroll run that was in the middle of building. Then it killed the retry.

When the dust settled, the retries started hitting Procore's limit of 600 requests an hour, which every module shares. The job had `$tries = 1`, so a single "too many requests" failed it for good, and leftover copies of the killed runs failed instantly with "attempted too many times". Each of those sent HR an email.

We changed three things.

**Wait out rate limits instead of failing.** The job now releases itself back onto the queue for ten minutes when Procore says slow down:

```php
public int $tries = 8;
public int $maxExceptions = 1; // real errors still fail right away

if ($rateLimited && $this->attempts() < $this->tries) {
    $this->release(600);

    return;
}
```

`$maxExceptions = 1` is what makes a high `$tries` safe. Releasing counts as an attempt, but throwing an exception fails the job on the first one.

**Ignore leftover copies.** A job that wakes up for a run that's already finished or failed now does nothing:

```php
if ($run === null || in_array($run->status, [PayrollRun::READY, PayrollRun::FAILED], true)) {
    return;
}
```

**Look for killed runs more often, and retry more than once.** A scheduled command marks runs that have been "building" for 25 minutes as stale and queues them again, up to four times a week. It used to run every ten minutes and retry once.

## The scheduler

On Cloud, the scheduler is a switch on the App instance. Turn it on, deploy, and Cloud runs `schedule:run` every minute for you. No cron to set up. Everything else lives in `routes/console.php`, like any Laravel app:

```php
Schedule::command(ReapStalePayrollRuns::class)
    ->everyFiveMinutes()
    ->withoutOverlapping(10);
```

`withoutOverlapping` takes a lock in the cache, so a slow run doesn't stack up behind itself. The `10` is how many minutes the lock lasts if the process dies without releasing it. Keep it short: a lock that outlives a deploy can silently skip your task until it expires.

Cloud also has a separate list of scheduled commands per instance in the dashboard and CLI. We don't use it; we keep the whole schedule in code so it's reviewed and versioned like everything else.

## Adding a worker without guessing

When a module needs a new queue, we add its worker with the [Laravel Cloud CLI](https://laravel.com/cloud/docs/api/cli). We started this from the dashboard, but the CLI is easier to repeat and review. Usually my coding agent runs it, and I approve the command first.

```bash
cloud background-process:create inst-a26e4e28-... \
  --type=custom \
  --command='php artisan queue:work bulk --queue=payroll --tries=1 --timeout=1300' \
  --processes=1 --json -n
```

Two habits came from getting this wrong:

**Create a new process instead of editing an old one's command.** We don't trust an edited command to be picked up on the next deploy, so we treat processes as replaceable: add the new one, check it, then delete the old one.

**The process starts on the next deploy, not immediately.** When we added the payroll worker, no new deployment showed up for about two and a half minutes. A check in between showed 21 workers and no payroll. Wait for a deploy to finish before you go looking.

Then check the real thing, not the dashboard:

```bash
cloud command:run production --cmd='ps aux | grep queue:work' -n
```

```text
www-data  111  ...  php artisan queue:work bulk --queue=payroll --tries=1 --timeout=1300
```

If it's in `ps`, it's running. If it isn't, nothing else matters.

## What I'd do from day one

If I started clauger.io over:

1. Put the `default` queue on a managed queue and forget about it.
2. Give every slow or fragile module its own named queue and worker.
3. Write `$timeout`, the worker's `--timeout` and the connection's `retry_after` down together, in that order, smallest to largest.
4. Assume every job can be killed by a deploy at any moment, and make it safe to run again.
5. Move background work to a dedicated worker cluster once there are more than a handful of workers.

None of this is specific to Cloud. Cloud just makes the parts that aren't your code, like restarting workers, running the scheduler and scaling the default queue, someone else's job. The parts that are your code still need the care.

*More detail in the Laravel Cloud docs on [queues](https://cloud.laravel.com/docs/queues) and [workers](https://laravel.com/cloud/docs/workers).*
