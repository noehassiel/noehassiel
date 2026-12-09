---
title: Managing my Laravel Cloud apps from my coding agent with Cloud MCP
slug: managing-laravel-cloud-apps-from-my-coding-agent-with-cloud-mcp
category: Laravel Cloud
excerpt: Nine apps, two organizations and one coding agent. What I let it do on Laravel Cloud through MCP, what goes through the CLI instead, and what I never let it touch.
---

*Laravel gave me Cloud credits for this post, but the views are my own.*

I manage nine apps on <a href="https://cloud.laravel.com" rel="sponsored">Laravel Cloud</a> across two organizations. One is my own, with this site, a loyalty-card app, a wedding invitation site and a few client projects. The other is Clauger, the industrial company in the US where I lead software development.

I barely open the Cloud dashboard anymore. Most of what I used to click through, I now ask for in plain words, and my coding agent does it through the [Laravel Cloud MCP server](https://laravel.com/cloud/docs/mcp-server). This post is what that looks like day to day: where it's great, where I switch to the CLI, and the rules that keep it from becoming a liability.

## The setup takes one line

I use [Amp](https://ampcode.com). Adding the Cloud MCP server is one command, and Cloud's docs list the equivalent for Claude Code, Cursor and Codex:

```bash
amp mcp add laravel-cloud cloud.laravel.com/mcp
```

It signs in with OAuth, so there's no token to paste anywhere. From then on, every conversation can list applications, read environments and deployments, pull logs and metrics, and change things too: environment variables, background processes, domains, deployments.

Each Amp conversation runs in its own cloud sandbox with my repository checked out. So the agent has Cloud on one side and my code on the other. That's the combination that matters. It can read the error in production *and* open the file it points at.

## Asking questions I used to click for

The first thing I asked, out of curiosity, was for an inventory of everything I run. One call to list organizations, one to list applications with their environments, and I had a table I'd never bothered to make:

| What | Answer |
| --- | --- |
| Apps | 9 across 2 organizations |
| PHP | 8.5 everywhere except one app on 8.4 |
| Deploys | push-to-deploy on all nine |
| Hibernation | on for five, off for the four that need to answer instantly |

Small, but it caught something: one app had its `migrate --force` deploy command commented out. Good to know before the next migration ships and quietly doesn't run.

The questions I ask most are smaller and more urgent. "Why did the last deploy fail?" I wrote [a whole post about that one](/blog/finding-out-why-a-deploy-failed-by-asking-your-coding-agent). The other is "is production actually broken, or is it us?"

## "Is it the cache, or is it us?"

One evening, three errors showed up in Nightwatch within fifteen minutes, all from clauger.io, all pointing at Redis:

- `Undefined array key 1` inside Laravel's own `RedisQueue`, in a queue worker
- `read error on connection to tls://cache-...caches.laravel.cloud:6379` while rendering a page
- `RedisException: Connection timed out` when a user asked our internal AI assistant a question, which left them with a 500 error

Three errors that look like an outage. I asked the agent to check the cache itself before touching any code. It pulled, from Cloud:

- **The cache resource:** Valkey, status `available`, about 17 MB used of 250 MB, eviction policy `allkeys-lru`.
- **Cache metrics for the window:** reads and writes steady around 36 per second, with a short dip to about 30 at the exact minute of the first error. Nothing unusual at the other two.
- **Recent deployments:** the previous deploy finished two hours earlier, and the next one started *after* all three errors. So a deploy didn't cause them.

Its conclusion was careful: the cache didn't fail or restart. There was a brief blip, and our code didn't handle it well. That changed the fix completely. Instead of resizing the cache, we made the one action that returned a 500 survive a Redis hiccup. The assistant now catches the failure when it queues the answer, marks it as failed, and tells the user "Couldn't start answering just now. Please ask again." The user gets an honest message, not a 500 and a question stuck as "processing" forever.

Without the agent, I'd have opened four dashboards, lined up timestamps by hand, and probably resized the cache to feel like I'd done something.

## When the agent should *not* see the value

Here's where I learned to slow down.

On the wedding site, we switched its MCP server from a simple token to OAuth with Laravel Passport. Passport needs a private and a public key in the environment. The agent could have generated them and written them to Cloud with one tool call. It didn't, and it was right not to. Anything passed through a tool call ends up in the conversation's history, and a private key doesn't belong in a chat log.

Instead, it gave me the `openssl` commands to run on my own Mac and asked me to paste the keys into the Cloud dashboard myself. It held the push until I said they were in, because pushing to `master` deploys to production right away, and the OAuth version would have gone live without its keys.

Two Cloud details surfaced along the way, and both cost me time:

- **Multiline values need double quotes.** The environment editor reads `.env` format, so an unquoted PEM key keeps only its first line. My first attempt also had a stray space after the `=`.
- **Cloud masks variable values in API responses.** The agent could confirm the keys existed, but not that they were well formed. So it checked from the outside after the deploy: a request with a fake token got `401 Unauthenticated`, which proves the public key loads. A request to `/oauth/token` got `invalid_client`, which proves the private key does.

Once OAuth worked, the agent deleted the old `MCP_TOKEN` variable through MCP. Deleting a variable nobody uses anymore is exactly the kind of chore I want it to do.

My rule since then: **the agent can manage secrets, but it never handles their values.** For secrets on clauger.io, we write the steps down for the agent to use with the [Cloud CLI](https://laravel.com/cloud/docs/api/cli), piping the value from a shell variable so it never appears in the conversation:

```bash
printf '%s' "$PAYCHEX_SECRET_VALUE" | cloud secret:create --name=PAYCHEX_CLIENT_SECRET --json -n
```

That same prompt tells it to check that the variable isn't empty with `test -n`, compare key names only, and stop at the first error. It doesn't reach for anything clever.

## MCP or CLI?

I use both, and the line between them is pretty clear by now:

| Use MCP for | Use the CLI for |
| --- | --- |
| Questions: deploys, logs, metrics, issues | Anything I want repeatable or scripted |
| One-off reads across several apps | Secrets, piped from a variable |
| Small, approved changes in conversation | Background processes on a busy app, where I want the exact command in the history |

The CLI also has a trap worth knowing. It reads the `LARAVEL_CLOUD_TOKEN` environment variable first, and that token belongs to one organization. While setting up the sandbox for this very post, the setup script stopped with:

```text
The API token in LARAVEL_CLOUD_TOKEN belongs to [ClaugerUSA], not [noe-bandala].
```

The sandbox had my work token, and this repository points at my personal organization. The CLI refused instead of deploying to the wrong place, which is the behavior you want. But if you work across organizations, give each project the token for its own organization, and scope it. Cloud lets you limit a token to certain permissions and certain environments.

## The rules live in the repo

The most useful thing I did wasn't connecting MCP. It was writing down what the agent may do, in the repository, where every agent reads it before working. This site's `AGENTS.md` has a table with the app, its single environment (which is production), its domains, and this:

```text
Every write here touches production. Ask the user before deploying,
changing environment variables or secrets, or running `cloud command:run`
or `cloud tinker`.
```

That's the whole policy. Reading is free. Writing waits for me. The agent doesn't have to guess, and I don't have to remember to say it every time.

## What it's like, honestly

It's like working with a colleague who has read every log line and never gets tired of lining up timestamps. Most of the value is in reading. It saves me the twenty minutes between "something is wrong" and "here's what's wrong", and that's the twenty minutes when I'm most likely to do something rash.

It isn't magic. It knows only what Cloud keeps, and it can be confidently wrong. In one session it told me to connect a client to the app's `laravel.cloud` URL, which is turned off on that app; the real address is the custom domain. Whenever its answer depends on something it hasn't checked, I ask it to check.

If you're on Cloud and already use a coding agent, connect the MCP server this week, before you need it. Start with questions. Add writes slowly, and write the rules down before you do.
