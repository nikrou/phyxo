# Phyxo 5.1.0 - 2026-12-29

- Fix privacy level of photos, tag moderation and legacy API
- Fix expiry, reuse and forged host of password reset links
- Escape tag names in page titles and values written by the installer
- Require a form and a token to delete photos and albums and to manage extensions
- Fix renaming, duplicating and merging tags in the administration
- Require a form and a token to manage tags and groups
- Require a form and a token for the maintenance actions
- Remove the button to lock the gallery, which never worked
- Require a token to update Phyxo
- Fix the link to a major update when a minor update is also available
- Require a token to change the album permissions of a user
- Fix administrators able to become webmasters or to change the account of a webmaster
- Fix visitors able to change, validate or delete the comments of other users
- Require a form and a token to manage comments and in the batch manager
- Fix deleting multiple size images in the batch manager
- Require a form and a token to change the configuration and the menus
- Fix saving the configuration of photo sizes
- Fix resizing of original photos always enabled when the photo sizes are saved
- Fix the default comments order, never saved nor used
- Require a form and a token to create, change, move and sort albums
- Fix the options pages of albums (lock, comments, representative) changing the public or private status instead
- Fix the automatic order of albums and the photo order chosen for an album
- Fix the links of albums and tags to the batch manager
- Require a form and a token to change photos, synchronize their metadata and add uploaded photos to the caddie
- Require a token to manage notifications by mail and to change the settings of a theme
- Require a form and a token to change favorites and to rate photos (themes with their own templates must be adapted)
- Fix the advanced search by tags and by dates, and show the errors of its form
- Fix the page of the search rules, which also showed the names of private albums
- Fix locking several albums at once: only the last one and its sub-albums were locked (check the albums locked this way)
- Fix the search in several albums with their sub-albums
- Fix the automatic order of albums by date
- Fix deleting an album with sub-albums on MySQL and MariaDB
- Fix the synchronization of the metadata of several photos: each photo received the tags of all the photos
- Fix emptying the comment of an album
- Fix the deletion of photos: the original files were left in the upload directory
- Fix adding photos and changing their albums with the legacy API
- Fix deleting an album with the legacy API: photos that are also in another album are kept

# Phyxo 5.0.3 - 2026-12-24

- Fix security issues on album permissions, album thumbnails and names of tags

# Phyxo 5.0.2 - 2026-12-22

- Fix small security issue

# Phyxo 5.0.1 - 2026-12-20

- Fix small issues
- Fix upgrade

# Phyxo 5.0.0 - 2026-12-13

- Ignore album with no representative picture
- Fix issue #170 : unvalidated image comments exposed by pwg.images.getInfo. Thanks to Ludovic (http://github.com/lhirlimann)
- Fix installation

# Phyxo 4.0.0 - 2025-03-30

- Use DSN for Doctrine instead of database.yaml file parameters
- Use Enums instead of string constants (images sizes, privacy levels, plugins states,...)
- Use attributes for routes. No more route files definitions

# Phyxo 3.0.0 - 2024-04-27

- upgrade to symfony 6.4 (php 8.2 at least)
- Refactoring to simplify new theme integration

# Phyxo 2.5.0 - 2023-04-24

- allow to manually rotate images from batch actions
- upgrade to symfony 6.2 (php 8.1 at least)

# Phyxo 2.4.0 - 2022-10-30

- updates Treflez theme dependencies (Photoswipe,...)
- Reword category in album (the same for plural forms)

# Phyxo 2.3.0 - 2022-02-28

- Remove site Entity. Not used anymore.
- Use abstraction to manipulate images (imagine/imagine library)
- Move to Symfony 5
- Use Symfony forms
- Revamp calendar views
- Plugin example : language switcher

# Phyxo 2.2.0 - 2021-11-06

- no more database config file in local/config. Use config/database.yaml instead.
- move back index.php in public directory
- replace atoum by phpunit for tests
- add plugin system

# Phyxo 2.1.0 - 2021-02-20

- upgrade to Symfony 4.4 (use HttpClient instead of guzzle, use Mailer instead of Swiftmailer)
- use Doctrine as database abstraction layer through Doctrine::DBAL and Object Relation Mapper through Doctrine::ORM

# Phyxo 2.0.4 - 2021-02-17

- fix upgrade : missing update URL when severals upgrades are available

# Phyxo 2.0.3 - 2021-01-30

- fix smalls issues preventing major upgrade

# Phyxo 2.0.2 - 2020-07-27

- updates php dependencies
- updates administration theme dependencies
- updates Treflez theme dependencies
- fix small issue setting guest params

# Phyxo 2.0.1 - 2020-04-21

- updates some translations
- fix various bugs (missing titles on albums pages). Thanks to @regexgit for report
- fix batch actions (missing localStorage keys and datepicker library). Thanks to @regexgit for report
- restore image ordre configuration in theme. Thanks to @regexgit for report

# Phyxo 2.0.0 - 2020-04-13

- move all administration URL under symfony routing. Fix #34.
- remove deprecated functions/methods : delete_elements, delete_element_files, safe_version_compare, get_icon, get_moment, create_navigation_bar
- use symfony translation system. Fix #37
- use voters for permissions. Fix #26
- use symfony event system. Fix #22
- remove Smarty and use Twig as template engine
- add favicon (and logo)

# Phyxo 1.10.3 - 2019-10-24

- Fix menubar incorrectly saved causing error 500
- Fix small issues in template: links to home, links to calendar

# Phyxo 1.10.2 - 2019-10-05

- Fix issue #36 installation process was broken. .env file was missing preventing installation process to start. Thanks to @regexgit

# Phyxo 1.10.1 - 2019-09-07

- Fix upgrade from branch 1.9. Upgrade script has not the correct name.

# Phyxo 1.10.0 - 2019-09-05

- Move webservice and media factory (i.php) under symfony router.
- Use symfony sessions.
- Default theme is now Treflez.
- Add symfony commands to install phyxo, create or list users.

# Phyxo 1.9.8 - 2019-09-02

- Fix issue with upgrade link on admin area index page.
- URL update was not correct
- Prepare upgrade process for next major release

# Phyxo 1.9.7 - 2019-01-12

- Fix issue preventing users using nginx as http server to connect.

# Phyxo 1.9.6 - 2018-12-31

- Fix random page when no photos.
- Fix retrieve of elegant config after upgrade
- Fix permission on image (space after comma in explode function)

# Phyxo 1.9.5 - 2018-12-24

- Small misspelling fix
- Fix empty collation for mysql.

# Phyxo 1.9.4 - 2018-12-23

- Fix more small issues using my new friend PHPStan

# Phyxo 1.9.3 - 2018-12-09

- Fix many small issues in various files: thanks to PHPStan
- Improve upgrade.
- Upgrade symfony to 4.2.1
- Fix assets path for Elegant theme.

# Phyxo 1.9.2 - 2018-12-02

- No question mark in url (default)
- Fix misspelling in Favorites repository
- Fix small regression in derivative params.

# Phyxo 1.9.1 - 2018-11-17

- Fix migration from 1.8.0. Forget to remove old php files.

# Phyxo 1.9.0 - 2018-11-16

- Improve installation process
- Admin responsive.
- Use Symfony in front of Phyxo. Use severals components
- Sanitize code. (Work in progress : lot of work to do)

# Phyxo 1.8.0 - 2018-07-03

- Make an admin theme responsive (more work to do)

# Phyxo 1.7.0 - 2018-01-20

- Remove template extensions. Use inheritance instead.
- PHP minimum version is now 7.0.0. PHP 5 reaches end of life and is now only security fixes.
- Switch to Swiftmailer instead of phpmailer

# Phyxo 1.6.5 - 2017-03-14

- Fix warning in session start

# Phyxo 1.6.4 - 2017-01-12

- Fix security issue with phpmailer

# Phyxo 1.6.3 - 2017-01-05

- Fix issue #9. Problem to update.

# Phyxo 1.6.2 - 2017-01-05

- Fix issue #8. Update plupload
- Fix links to image in admin area
- Fix security issue with phpmailer

# Phyxo 1.6.1 - 2016-12-07

- Fix issue #6. Themes were incorrecly retrieved from database.
- Fix small issue in installation.

# Phyxo 1.6.0 - 2016-12-06

- Remove fetchRemote. Mark as deprecated.
- Refactoring of TabSheet class
- Refactoring of plugins, themes and languages classes
- move admin.php to admin/index.php
- Add sessions class.
- Remove session_regenerate_id.
- use non minified js files.

# Phyxo 1.5.0 - 2016-02-09

- Move webservice to Phyxo namespace
- Move Calendars to Phyxo namespace
- Fix issue with session_regenerate_id with php < 7.0.3
- Remove serialize for some configuration keys. Add migration script
- No more pngfix

# Phyxo 1.4.1 - 2016-02-02

- Fix issue with php 7 and old Smarty release.
  Thanks to Julien <mailto:lolop@openmailbox.org>

# Phyxo 1.4.0 - 2015-05-10

- Fix missing dependency
- Add repositories for comments and users
- Fix severals issues.
- DBLayer::in could accept commat separated value instead of array

# Phyxo 1.3.0 - 2014-12-25

- Fix issue in menu mangement
- Change copyright to map new domain name : phyxo.net (wip)
- Fix issue with Behat dependencies
- Add moderation for tags added/removed by visitors
- Several fixes

# Phyxo 1.2.1 - 2014-12-14

- Fix issue for missing files in archive
- Fix upgrade core.

# Phyxo 1.2.0 - 2014-09-28

- Add javascript tests using [Jasmine](http://jasmine.github.io/)
- Add php unit tests using [Atoum](http://atoum.org/)
- Add functional tests using [Behat](http://www.behat.org).
- Remove some @ for Smarty (@translate becomes translate)
- Make assets (js, css, images) for admin independant of public pages
- Replace count(\*) by count(1)
- Replace array_from_query by query2array
- Move Themes, Plugins, Languages, Updates classes to Phyxo namespace
- Use anonymous function instead of create_function construction
- Use DBLayer instead of functions
- user_tags plugin will have its own repository
- Use sql-formatter to display queries
- Add jquery-migrate to show warning for old jquery syntax.
- Allow visitors to add/remove tags to photos

# Phyxo 1.1.0 - 2014-07-11

- Merge from upstream
- Now use multiple html form to upload media instead of flash plugin.

# Phyxo 1.0.1 - 2014-04-18

- Fix issue in session
- Update about page
- Fix issue when updating categories user cache
- Fix issue in SQLite (missing close function)
- Add user_tags plugin in core plugins

# Phyxo 1.0.0 - 2014-04-17

- first public release
