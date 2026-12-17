# Project: Email marketing platform (like Mailchimp)

Built with Laravel by one developer, with a team of AI agents in .claude/agents/.

## Features
- Login / register
- Contact lists with CSV import
- Email editor and templates
- Send campaigns (queued)
- Unsubscribe link
- Reports: sent, opened, clicked

## Rules for all agents
- Small changes, one feature at a time.
- Run `php artisan test` after every change.
- Never send emails inside a web request; always use queued jobs.
- Never send to unsubscribed, bounced or complained contacts.
- Never print or commit secrets from .env.
- Explain results in simple English.

## The team
- project-manager: plans and splits work
- business-analyst: requirements and acceptance criteria
- ui-designer: screens and flows
- frontend-developer: Blade views, JavaScript, editor
- backend-developer: controllers, models, jobs, queues
- email-deliverability: sending errors, mail providers, spam
- qa-tester: tests and bug reports
- devops: server, deploy, queue workers, backups
