# Satisfy [![Tests](https://github.com/ferkert/satisfy/actions/workflows/phpunit.yaml/badge.svg)](https://github.com/ferkert/satisfy/actions/workflows/phpunit.yaml)

[Satis Composer repository manager](http://getcomposer.org/doc/articles/handling-private-packages-with-satis.md) with a simple web UI.

<p>
  <img src="http://project-satisfy.github.io/satisfy/images/list.png" width="280" height="235" alt="Satis: list composer repositories"/>
  <img src="http://project-satisfy.github.io/satisfy/images/create.png" width="280" height="235" alt="Satis: add a new composer repository"/>
  <img src="http://project-satisfy.github.io/satisfy/images/update.png" width="280" height="235" alt="Satis: update an existing composer repository"/>
</p>

## Introduction

Satisfy provides:

* a Web UI: A CRUD to manage your satis configuration file
* user accounts: a login form for the browser, HTTP Basic for Composer
* a webhook endpoints for the most popular version control systems
* Satis itself

Satisfy ease your satis configuration management. It provides a simple web UI over Satis to avoid a hand-editing of the satis.json configuration file. All repositories from a composer.lock file can also be imported via upload.


## How it works?

Basically, it just reads/writes the satis.json file and provides a web CRUD.

* On each HTTP request, the satis.json is loaded.
* If a write occurs in this file, a backup is made in var/satis/

## Installation

### Composer

* Clone project `git clone https://github.com/ferkert/satisfy.git`
* Download composer `wget http://getcomposer.org/composer.phar`
* Install `php composer.phar install -n`

### Satis configuration

* Either define your [default/existing satis configuration](http://getcomposer.org/doc/articles/handling-private-packages-with-satis.md)
* or use interactice satis CLI tool `./bin/satis init`
* or submit form at /admin/configuration

By default, the `satis.json` file is expected at the project root, but You can set another path under the parameter `satis_filename`.

### Application configuration

* Customize `config/parameters.yml` according to your needs. It is created from `config/parameters.yml.dist` on `composer install` and overrides the defaults from `config/services.yaml`.

### Users

Everything except the login page, the webhooks and the static assets needs an account: the package page, the Composer repository files and the admin interface. Users can read the package page and install packages with Composer; only admins can manage the repository under `/admin`.

Accounts live in `users.json` in the project root (set `USERS_FILE` to use another path, never one inside `public/`). Passwords are stored only as hashes.

Admins manage the accounts under `/admin/users` (*Users* in the navigation): add users, set a new password or the admin role, and delete users. The username cannot be changed, since it is also the Composer login. To keep at least one admin, an admin can neither delete their own account nor remove their own admin role; changing their own password keeps them signed in.

The console creates the first admin and helps when no admin can sign in any more. Run it as the user that runs the web server:

```
bin/console satisfy:user:add alice --admin   # first admin, or a new password for a locked-out one
bin/console satisfy:user:add bob             # read-only user
bin/console satisfy:user:remove bob
```

`satisfy:user:add` asks for the password twice. Both the console and the admin interface accept usernames of letters, digits, `.`, `_` and `-`, and passwords of at least 8 characters. For an existing user, `satisfy:user:add` sets a new password and role. Changes apply at once, also to users who are signed in.

### Composer authentication

Composer authenticates with HTTP Basic, using the same accounts. Without stored credentials it asks for a username and password; to store them for the repository's host:

```
composer config --global http-basic.satis.example.org <username> <password>
```

### Upgrading from a version without users

Earlier versions built the repository into `public/`, had an optional login (`admin.auth`) and let Composer in without credentials. After updating:

1. Delete the old build files from `public/`: `packages.json`, `index.html`, `p2/`, `include/` and an archive directory, if it is there. The web server serves them without a login; the admin interface warns while `public/packages.json` exists.
2. Create the first admin: `bin/console satisfy:user:add <name> --admin`.
3. Configure Composer credentials on every client that uses the repository (see [Composer authentication](#composer-authentication)).
4. Save the configuration once (*Configuration → Save configuration*) and run a build. Until then, an old `satis.json` keeps `"output-dir": "public"`, and a plain `bin/satis build` still writes there.
5. Remove `admin.auth` and `admin.users` (plain-text passwords) from `config/parameters.yml`.
6. Update calls of `satisfy:rebuild`: the `output-dir` argument is gone, so `satisfy:rebuild satis.json <dir>` would now treat `<dir>` as a package name. Use `satisfy:rebuild [file] [packages…]`.

## Run Satisfy

Create a web server pointing to the `public` directory and create a first admin (see [Users](#users)). Browse to »/admin/« to manage the `satis.json`. The repository is available after the first Satis build.

### Satis packages definition generation

Since Satisfy does only manages the Satis configuration file, it is necessary to build the package definitions using Satis.

A bin shortcut to Satis is already included in Satisfy. Satis writes the repository to `var/repository`, outside the document root; Satisfy serves the files from there to signed-in users only. The output directory is fixed, any `output-dir` in `satis.json` is ignored and replaced when the configuration is saved.

```
./bin/satis build satis.json var/repository
```

### Automatically build a single package using WebHooks

A webhook rebuilds only the repository that received a push. This is faster than a full build, and you do not need to run builds on a schedule or start them in the admin interface.

Satisfy has endpoints for GitHub (`/webhook/github`), GitLab (`/webhook/gitlab`), Gitea (`/webhook/gitea`), Bitbucket (`/webhook/bitbucket`) and DevOps (`/webhook/devops`). They need no account, but the VCS host must be able to reach your Satisfy instance. Satisfy looks up the repository by its URL in `satis.json` and answers `400 Cannot find specified repository` if it is not there. Bitbucket webhooks are accepted only from Atlassian's IP ranges.

#### GitHub

1. Set a secret in `.env.local`, for example a random string from `openssl rand -hex 32`:

   ```
   GITHUB_SECRET=<random string>
   ```

2. In the GitHub repository, open *Settings → Webhooks → Add webhook* and fill in:
   * *Payload URL*: `https://satis.example.org/webhook/github`
   * *Content type*: `application/json`. Satisfy cannot read GitHub's default, `application/x-www-form-urlencoded`.
   * *Secret*: the value of `GITHUB_SECRET`
   * *Which events would you like to trigger this webhook?*: *Just the push event*

On each push, Satisfy checks the signature, answers `OK` at once and then builds only this repository. GitHub sends a ping when you save the webhook; Satisfy treats it like a push, so *Recent Deliveries* shows right away whether the setup works.

**Always set `GITHUB_SECRET`.** Without it, Satisfy does not check the signature, and anyone who knows the URL can start builds.

The repository has to be in `satis.json` with one of the URLs GitHub sends for it, such as `git@github.com:vendor/package.git` (`ssh_url`) or `https://github.com/vendor/package.git` (`clone_url`). The parameter `github.source_urls` lists the payload fields Satisfy compares.

#### Adding repositories automatically

By default, a push from a repository that is not in `satis.json` is rejected. With `github.auto_add_repo` set to `true` in `config/parameters.yml`, Satisfy adds the repository and builds it:

```yaml
parameters:
    github.auto_add_repo: true
```

* The repository is added with the type `git` (`github.auto_add_repo_type`) and the first URL from `github.source_urls` that the payload contains. By default that is the SSH URL, so the server needs an SSH key with access to the repository. For HTTPS, put `clone_url` first:

  ```yaml
  parameters:
      github.source_urls: [ 'clone_url', 'ssh_url', 'git_url', 'svn_url' ]
  ```

* Anyone who can send a valid webhook can add repositories this way. Enable it only together with `GITHUB_SECRET`.

The defaults of these parameters are in `config/services.yaml`; `config/parameters.yml` overrides them (see [Application configuration](#application-configuration)).

## Frontend

The admin interface and the package page use [Bootstrap 6](https://getbootstrap.com/) (CSS only) and a small dependency-free script, `public/js/app.js`. All files are served from `public/`; neither page loads anything from a CDN or any other external host. Icons are inline SVGs from [Bootstrap Icons](https://icons.getbootstrap.com/) in `templates/_icons.html.twig`.

Bootstrap is a pinned npm dev dependency. The copied files in `public/css/` are committed, so running Satisfy does not need Node.js. To update Bootstrap, change the version in `package.json`, then copy the new files and commit them:

```
npm install
npm run assets
```

Bootstrap 6 relies on recent CSS features (cascade layers, `light-dark()`, relative colours), so the interface needs a current browser. It follows the system light or dark mode.

### Package page

Satis writes the package page (`var/repository/index.html`) during the build, and Satisfy serves it at the root URL. Satisfy ships its own template for it, `templates/package_page.html.twig`, in the style of the admin interface: a package filter, versions that copy their require line, and package names that link to the package detail pages.

A detail page, `/packages/{vendor}/{package}`, shows a package the way packagist.org does: the `composer require` command with a copy button, all versions (branches first, then tags from the highest down), and for the selected version its dependencies, links, authors and keywords. Without `?version=…` it shows the highest stable release, or the highest pre-release or the first branch if there is none. Dependencies that this repository has link to their own detail page. Satisfy renders the detail pages on every request from the metadata of the last build (`var/repository/p2/`), so they need no build of their own and show new versions at once. Like the package page, they need an account.

New configurations use this template automatically. For an existing `satis.json`, set *Configuration → Twig template* to `templates/package_page.html.twig` (`"twig-template"` in `satis.json`) and run a build. Leave the field empty to get the default Satis page.

## Authors

* Ludovic Fleury - <ludo.fleury@gmail.com> - <http://twitter.com/ludofleury>
* Julius Beckmann - <satisfy@h4cc.de> - <https://twitter.com/h4cc>
* Ramūnas Dronga - <satisfy@ramuno.lt>
* Vitalis Ferkert - <info@devvi.de>

## License

Satisfy is licensed under the MIT License - see the LICENSE file for details

