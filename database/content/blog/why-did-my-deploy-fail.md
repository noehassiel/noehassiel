---
title: Finding out why a deploy failed by asking your coding agent
slug: finding-out-why-a-deploy-failed-by-asking-your-coding-agent
category: Laravel Cloud
excerpt: Three real failed deploys on Laravel Cloud, how my coding agent read the logs for me, and the one it honestly couldn't explain.
---

*Laravel gave me Cloud credits for this post, but the views are my own.*

I run nine apps on <a href="https://cloud.laravel.com" rel="sponsored">Laravel Cloud</a>. Seven are mine, including this site. Two belong to Clauger, the industrial company in the US where I lead software development. Every one of them deploys on push to the main branch.

Push-to-deploy is wonderful right up until a push fails and you're about to walk into a meeting. The biggest of those apps, clauger.io, has gone through 1,719 deployments. 76 of them failed. Almost every failure had a boring reason. The skill isn't fixing it, it's finding the boring reason fast.

These days I don't open the dashboard for that. I ask my coding agent. Here's how that works, with three real failures: two it solved in minutes, and one nobody could explain.

## The setup

I use [Amp](https://ampcode.com) as my coding agent. Each conversation runs in its own cloud sandbox with my repo checked out, so it can read the code, run the tests and talk to the outside world. For Cloud, it has two ways in:

- The [Laravel Cloud MCP server](https://laravel.com/cloud/docs/mcp-server), connected once in Amp. It gives the agent tools like *list deployments*, *get deployment* and *get deployment logs*.
- The [Laravel Cloud CLI](https://laravel.com/cloud/docs/api/cli), with an API token stored as a secret, for anything I want scripted and repeatable.

So when I write "why did the last deploy of returnpolicy.cc fail?", the agent does roughly this:

```js
const failed = await list_deployments({
  organization_id,
  environment_id,      // production
  status: "failed",
})

const logs = await get_deployment_logs({
  organization_id,
  deployment_id: failed.data[0].id,
})
```

The logs come back as steps: clone, build environment, build commands, deploy commands, update stack, route traffic. Each one has a status and its output. The agent finds the first step that failed and reads its output, which is exactly what I'd do, minus the scrolling through 140 lines of `Installing ...`.

## Case 1: a name that was 7 characters too long

**returnpolicy.cc, November 1, 22:54 UTC.** A loyalty-card app I built. I pushed a feature that records which system emails each customer has already received. The deploy failed. So did the next push, two minutes later.

The agent came back with this line from the deploy commands step:

```text
SQLSTATE[42000]: Syntax error or access violation: 1059
Identifier name 'system_email_deliveries_system_email_recipient_type_recipient_id_unique'
is too long
```

Laravel builds index names from the table and column names. That one is 71 characters. MySQL allows 64.

Why didn't the tests catch it? Because the test suite runs on SQLite in memory, and SQLite doesn't care how long your index names are. Production runs on a Laravel Cloud MySQL database, which does.

The second failure was a different error: `Table 'system_email_deliveries' already exists`. MySQL doesn't roll back schema changes, so the first attempt created the table and then died on the index. The second attempt tripped over the half-finished table.

The fix covered both:

```php
Schema::dropIfExists('system_email_deliveries');

Schema::create('system_email_deliveries', function (Blueprint $table) {
    $table->id();
    $table->string('system_email');
    $table->morphs('recipient');
    $table->string('email');
    $table->timestamps();

    $table->unique(['system_email', 'recipient_type', 'recipient_id'], 'system_email_deliveries_unique');
});
```

The `dropIfExists` is only safe because that table was brand new and empty. Don't copy it into a migration for a table with real data.

The fix went live at 23:08, about fourteen minutes after the first failure. The part I want you to notice: **customers never saw any of this.** In both failed deploys, the "update stack" and "route traffic" steps show as cancelled. Cloud kept serving the last good release while I fixed the migration. A failed deploy on Cloud is an annoyance, not an outage.

Later that evening another commit got the suite passing on MySQL too, so this class of bug shows up before the push next time.

## Case 2: six red builds in forty minutes

**clauger.io, November 23, 21:02 to 21:42 UTC.** Six deploys in a row failed at the build step. Each one was a different commit, a different feature of the same module, pushed one after another.

When builds fail in a row, the newest failure is the wrong place to start. I asked the agent to compare all six. Same line, every time:

```text
PHP Fatal error: Cannot use Livewire\Attributes\Url as Url because
the name is already in use in /var/www/html/app/Livewire/Ppa/Show.php on line 30
```

The component imported Laravel's `URL` facade and Livewire's `#[Url]` attribute. PHP class names aren't case-sensitive, so those two imports collide. It died during `composer install`, when `php artisan package:discover` boots the app, so the build never even reached `npm run build`.

The fix was one line, an alias:

```php
use Illuminate\Support\Facades\URL as SignedUrl;
use Livewire\Attributes\Url;
```

It deployed at 21:54. Again, production stayed on the last good build for the whole forty minutes. The cost was a pile of red rows and a team wondering why their changes weren't live.

What I changed afterwards is how I ask. "Why did the last deploy fail?" gets you one answer. "Have the last few deploys failed for the same reason?" gets you the pattern.

## Case 3: the one the logs couldn't explain

**clauger.io, December 2, 12:44 and 12:48 UTC.** Two deploys failed with this, and nothing else:

```text
The deployment has failed unexpectedly, and we were unable to determine
the cause. Contact support for assistance.
```

Every build step had finished. The image was uploaded. The deploy itself just didn't happen. The next push, four minutes later, went through fine, and so did everything after it.

I'm including this one because it's where you find out whether your agent is useful or just confident. There was nothing in the logs to reason from. The honest answer was: this isn't your code, retry, and contact support if it repeats. It didn't repeat. Any story beyond that would have been made up, and a made-up root cause is worse than none, because you go and "fix" something that wasn't broken.

## How I ask

After a few months of this, my prompts for a failed deploy look like this:

```text
The last production deploy of clauger.io failed. Find the first step that
failed and quote the exact error line. Tell me whether production kept
serving the previous release. Check whether earlier failed deploys had
the same cause. Don't deploy or change anything; just tell me.
```

Each sentence earns its place:

- **"Quote the exact error line"** stops the agent from paraphrasing a stack trace into something vaguer.
- **"Whether production kept serving"** is the first thing I actually need to know. Usually the answer is yes, and my heart rate drops.
- **"Earlier failed deploys"** catches Case 2.
- **"Don't deploy"** matters because the same tools that read deployments can also start them.

That last rule also lives in the repo, so I don't have to repeat it. This site's `AGENTS.md`, which coding agents read before they work, says:

```text
Every write here touches production. Ask the user before deploying,
changing environment variables or secrets, or running `cloud command:run`
or `cloud tinker`.
```

Reading logs is free. Deploying to production is my call.

## What I'd tell you before you try it

The agent doesn't know anything you couldn't find in the dashboard. Every answer in this post came from the deployment logs Cloud already keeps. What it saves is the reading: finding the one failed step among nine, the one fatal line among 400, and noticing that six failures are really one.

If you deploy on push, set this up before you need it. The worst time to connect an MCP server is while a deploy is red.

*Laravel Cloud docs I used for this setup: the [MCP server](https://laravel.com/cloud/docs/mcp-server) and the [CLI](https://laravel.com/cloud/docs/api/cli).*
