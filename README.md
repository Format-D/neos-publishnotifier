# Neos CMS - Publisher Notifier

This package sends notifications every time someone publishes to an internal workspace. If the internal workspace 
already has unpublished changes it will not send notifications anymore to not spam slack channels or email inboxes.

Simply install the package via composer:

```bash
composer require codeq/publishnotifier
```

## Compatibility

This version requires Neos 9. For Neos 8 and older, use an earlier release.

With Neos 9 the notifications are sent by a catch-up hook on the pending changes projection
(`Neos.Neos:PendingChangesProjection`) of the `default` content repository. To use the package with another content
repository, register the hook for its preset as in `Configuration/Settings.ContentRepositoryRegistry.yaml`.

Notifications are not sent while the content repository is set up or its projections are replayed. A failed
notification is logged and does not affect the publication.

## When to notify

```yaml
CodeQ:
  PublishNotifier:
    notify:
      internalWorkspace:
        onFirstChange: true       # publishing to a shared workspace WITHOUT unpublished changes
        onAdditionalChange: false # publishing to a shared workspace WITH unpublished changes
      publicWorkspace: false      # publishing to the live workspace
```

Publishing to a personal workspace never sends a notification.

## Message placeholders

The email subject, email body and Slack message are `sprintf` formats with these placeholders:

- `%1$s`: the name of the user who published
- `%2$s`: the title of the target workspace
- `%3$s`: the absolute URL of the workspace review in the Neos workspace module

The URL is built from `Neos.Flow.http.baseUri`. If it is not set, the URL of the current request is used.

## Configuration for email notifications

Emails are sent with [neos/symfonymailer](https://github.com/neos/symfonymailer). Configure its DSN first,
then the target email addresses together with the email content:
 
```yaml
CodeQ:
  PublishNotifier:
    email:
      enabled: true
      senderName: 'Neos'
      senderAddress: 'no-reply@neos-server.com'
      notifyEmails:
        - 'notifyme@example.com'
      subject: '%1$s has published changes'
      body: |+
        %1$s has published changes to the private workspace %2$s.
        Please review the changes and publish to live: %3$s
```

## Configuration for slack messages

In order to send messages to Slack you need to add an incoming WebHook to your Slack workspace. Read more about it here [https://api.slack.com/incoming-webhooks](https://api.slack.com/incoming-webhooks)

As the incoming webhooks are treated as Slack Apps they are bound to a single channel. Therefore you can configure multiple "postTo" to use several webhooks:

```yaml
CodeQ:
  PublishNotifier:
    slack:
      enabled: true
      postTo:
        myExampleTarget:
          webhookUrl: 'https://hooks.slack.com/services/...'
          clientSettings: [] # additional client configurations
      message: |+
        *%1$s* has published changes to the workspace *%2$s*.
        Please review the changes and publish to live: <%3$s|here>
```

Messages are sent with [alek13/slack](https://github.com/php-slack/slack). Read more about the possible client settings here: https://github.com/php-slack/slack#settings


## Possible Improvements

- Automatically get email addresses from all live-publishers.
- Show visual diff of changes
