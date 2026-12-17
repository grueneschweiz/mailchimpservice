# Mailchimp Service

[![build status](https://github.com/grueneschweiz/mailchimpservice/actions/workflows/tests.yml/badge.svg)](https://github.com/grueneschweiz/mailchimpservice/actions/workflows/tests.yml)
[![Coverage Status](https://coveralls.io/repos/github/grueneschweiz/mailchimpservice/badge.svg)](https://coveralls.io/github/grueneschweiz/mailchimpservice)

This project marks the glue between the
[weblingservice](https://github.com/grueneschweiz/weblingservice) and Mailchimp. It uses and wraps Mailchimp's
[REST API](https://mailchimp.com/developer/marketing/api/root/).

It is based on the fabulous [Laravel](https://laravel.com/) framework to speed up the development. Check out
the [docs](https://laravel.com/docs/)
and start contributing 😍.

## Contributing ...
... is cool, simple and helps to make the 🌍 a better place 🤩
1. Install [docker](https://store.docker.com/search?offering=community&type=edition)
1. Start docker
1. Clone this repo `git clone https://github.com/grueneschweiz/mailchimpservice.git`
1. `cd` into the folder containing the repo
1. Execute `docker compose run app composer install` and have a ☕️ while
   it installs.
1. Execute `docker compose run app sh -c 'cp .env.example .env && php artisan key:generate'` to generate the
   app secrets.
1. Execute `docker compose up -d` to start up the stack. The first time you run
   this command, it will take a minute or two. Subsequent calls will be much faster.
1. Do the db migrations: `docker exec -it wsapp_mailchimp bash` and `php artisan migrate`
1. After a few seconds: Visit [localhost:9001](http://localhost:9001). If you
   get a connection error, wait 30 seconds then try again.

### Docker Cheat Sheet

- Install: `docker compose run app composer install`
- Start up: `docker compose up -d`
- Shut down: `docker compose down`
- Execute Laravel CLI commands (enter container): `docker exec -it wsapp_mailchimp bash` use `exit` to escape the
  container.
  - add your first entry `php artisan endpoint:add myconfigfile.yml`
  - sync an instance from crm to mailchimp `php artisan sync:all toMailchimp myconfigfile.yml --limit=10 --offset=130`
  - sync an instance from mailchimp to crm `php artisan sync:all toCrm myconfigfile.yml --limit=100 --max=7000`

- Add dependency using composer: `docker compose run app composer require DEPENDENCY`

### Preserve unmanaged tags
By default, every sync to Mailchimp removes all tags of a contact that the service did not calculate itself
(including tags set by hand, by Mailchimp automations or by website forms). Set
`mailchimp.preserveUnmanagedTags.enabled: true` and list the tags the service may remove in
`mailchimp.preserveUnmanagedTags.managedTags` to remove only those tags (see `config/example.com.yml`).

- The list must contain every tag the service sets: tag fields, language tags, `mailchimpToCrm.newtag` and the
  values of autotag fields (e.g. interests and first level group names). A tag missing in the list is still added,
  but never removed. The sync to Mailchimp logs a warning for missing tag fields, language tags and the newtag.
  Values of autotag fields can't be checked.
- Tag names are compared case insensitive.
- Custom tags must not have the name of a managed tag, else they will be removed.

### Testing
In the main folder run `php vendor/phpunit/phpunit/phpunit tests` to run the tests locally. Or let it run in the container:
```bash
$ docker exec -it wsapp_mailchimp bash -c "php vendor/phpunit/phpunit/phpunit ./tests/Unit/Synchronizer/MailchimpToCrmWebhookSynchronizerTest.php --filter=testHandleMailchimpUpdate__unsubscribe"
```

### Tooling
#### Mailhog
All mail you send out of the application will be caught by [Mailhog](http://localhost:9020)

#### MySQL

Use the handy [phpMyAdmin](http://localhost:9010) or access the mysql CLI using
`docker exec -it wsmysql_mailchimp mysql --user=laravel --password=laravel laravel` 
