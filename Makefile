DIST=.dist
APP_NAME=phyxo
CORE_VERSION=$(shell grep "core_version:" ./config/parameters.yaml| sed -e 's/.*: //')
ifneq (, $(findstring '-dev',$(CORE_VERSION)))
  APP_VERSION=$(CORE_VERSION)'-'$$(date +%Y%m%d%H%M%S)
else
  APP_VERSION=$(CORE_VERSION)
endif
SOURCE=./*
TARGET=../target
COMPOSER=composer
PHP_VERSIONS=8.4 8.5 8.6

DEV_PATH=$(DIST)/$(APP_NAME)
ADMIN_THEME_PATH=admin/theme
PUBLIC_THEME_PATH=themes/treflez

ADMIN_MANIFEST=public/$(ADMIN_THEME_PATH)/build/manifest.json
PUBLIC_MANIFEST=$(PUBLIC_THEME_PATH)/build/manifest.json

.DEFAULT_GOAL := help
.PHONY: help behat behat-sqlite behat-mysql behat-pgsql unit-tests unit-tests-coverage phpstan lint front-tests checks

##
## Build phyxo
## -----------
##

config: clean ## prepare environment for building archive
	mkdir -p $(DIST)/$(APP_NAME)/bin
	cp -pr .env install templates translations config src \
	CHANGELOG.md LICENSE README.md $(DIST)/$(APP_NAME)/
	# only the files of public/ that belong to the release: a working copy also holds old builds and symlinks
	mkdir -p $(DIST)/$(APP_NAME)/public
	cp -pr public/index.php public/imgs $(DIST)/$(APP_NAME)/public/
	cp -p tools/.htaccess $(DIST)/$(APP_NAME)/

	cp -p composer.* symfony.lock $(DIST)/$(APP_NAME)/
	cp -p bin/console $(DIST)/$(APP_NAME)/bin/
	$(COMPOSER) install --no-dev -o -d $(DIST)/$(APP_NAME) --no-scripts

	# API Platform documentation assets: moved rather than linked from public/bundles, otherwise zip stores them twice;
	# ReDoc is disabled (api_platform.enable_re_doc) and there is no GraphQL
	mkdir -p $(DIST)/$(APP_NAME)/public/bundles
	mv $(DIST)/$(APP_NAME)/vendor/api-platform/symfony/Bundle/Resources/public $(DIST)/$(APP_NAME)/public/bundles/apiplatform
	rm -fr $(DIST)/$(APP_NAME)/public/bundles/apiplatform/redoc $(DIST)/$(APP_NAME)/public/bundles/apiplatform/init-redoc-ui.js \
		$(DIST)/$(APP_NAME)/public/bundles/apiplatform/graphiql-style.css $(DIST)/$(APP_NAME)/public/bundles/apiplatform/init-graphiql.js

	rm -f $(DIST)/$(APP_NAME)/bin/phpunit $(DIST)/$(APP_NAME)/bin/simple-phpunit $(DIST)/$(APP_NAME)/phpunit.xml.dist
	rm -fr $(DIST)/$(APP_NAME)/config/packages/dev $(DIST)/$(APP_NAME)/config/packages/test
	rm -f $(DIST)/$(APP_NAME)/config/services_dev.yaml $(DIST)/$(APP_NAME)/config/services_test.yaml
	rm -f $(DIST)/$(APP_NAME)/src/Log.php $(DIST)/$(APP_NAME)/config/services_prod.yaml $(DIST)/$(APP_NAME)/config/parameters_test.yaml

	# remove doc and useless stuff
	find $(DIST)/$(APP_NAME)/vendor -path '*/.git/*' | xargs rm -fr ;

	rm -fr $(DIST)/$(APP_NAME)/vendor/symfony/*/Tests					\
		$(DIST)/$(APP_NAME)/vendor/symfony/var-dumper/Test				\
		$(DIST)/$(APP_NAME)/vendor/symfony/mime/Test					\
		$(DIST)/$(APP_NAME)/vendor/symfony/http-client-contracts/Test			\
		$(DIST)/$(APP_NAME)/vendor/symfony/validator/Test				\
		$(DIST)/$(APP_NAME)/vendor/symfony/mailer/Test					\
		$(DIST)/$(APP_NAME)/vendor/symfony/http-foundation/Test				\
		$(DIST)/$(APP_NAME)/vendor/symfony/framework-bundle/Test			\
		$(DIST)/$(APP_NAME)/vendor/symfony/service-contracts/Test			\
		$(DIST)/$(APP_NAME)/vendor/symfony/doctrine-bridge/Test				\
		$(DIST)/$(APP_NAME)/vendor/symfony/service-contracts/Test			\
		$(DIST)/$(APP_NAME)/vendor/doctrine/deprecations/test_fixtures			\
		$(DIST)/$(APP_NAME)/vendor/psr/log/Psr/Log/Test					\
		$(DIST)/$(APP_NAME)/vendor/twig/twig/src/Test					\
		$(DIST)/$(APP_NAME)/vendor/doctrine/deprecations/tests				\
		$(DIST)/$(APP_NAME)/vendor/laminas/laminas-eventmanager/src/Test		\
		$(DIST)/$(APP_NAME)/vendor/openpsa/universalfeedcreator/test			\
		$(DIST)/$(APP_NAME)/vendor/twig/twig/doc					\
		$(DIST)/$(APP_NAME)/vendor/imagine/imagine/src/resources			\
		$(DIST)/$(APP_NAME)/vendor/symfony/intl/Resources/data/transliterator/emoji/	\
		$(DIST)/$(APP_NAME)/vendor/symfony/intl/Resources/data/currencies		\
		$(DIST)/$(APP_NAME)/vendor/symfony/intl/Resources/data/timezones

	# licenses must be redistributed with the packages
	find $(DIST)/$(APP_NAME)/vendor -type f \( -iname '*.md' -o -iname '*.rst' \) ! -iname 'LICENSE*' ! -iname 'COPYING*' -delete
	find $(DIST) -type f \( -name '*.js.map' -o -name '*.css.map' \) -delete

	# empty dirs
	mkdir -p $(DIST)/$(APP_NAME)/upload $(DIST)/$(APP_NAME)/media							\
	$(DIST)/$(APP_NAME)/themes $(DIST)/$(APP_NAME)/plugins $(DIST)/$(APP_NAME)/public/themes			\
	$(DIST)/$(APP_NAME)/var/cache/prod $(DIST)/$(APP_NAME)/var/cache/install/prod $(DIST)/$(APP_NAME)/var/log

	# add empty files in emty dirs
	touch $(DIST)/$(APP_NAME)/upload/.gitkeep $(DIST)/$(APP_NAME)/media/.gitkeep								\
	$(DIST)/$(APP_NAME)/themes/.gitkeep $(DIST)/$(APP_NAME)/plugins/.gitkeep $(DIST)/$(APP_NAME)/public/themes/.gitkeep	\
	$(DIST)/$(APP_NAME)/var/cache/prod/.gitkeep $(DIST)/$(APP_NAME)/var/cache/install/prod/.gitkeep $(DIST)/$(APP_NAME)/var/log/.gitkeep

	find $(DIST) -name '*~' -exec rm \{\} \;
	find $(DIST) \( -name '.env.local*' -o -name '.env.*.local' \) -exec rm \{\} \;
	sed -i -e 's/^APP_ENV=.*/APP_ENV=prod/' $(DIST)/$(APP_NAME)/.env

	rm -fr $(DIST)/$(APP_NAME)/vendor/symfony/phpunit-bridge
	find ./$(DIST)/ -type d -name '.git' | xargs -r rm -rf
	find ./$(DIST)/ -type f -name '.*ignore' | xargs -r rm -rf

config_assets:
	# copy only distrib plugins and themes
	cp -pr themes/treflez $(DIST)/$(APP_NAME)/themes/

	# copy admin theme
	cp -pr admin $(DIST)/$(APP_NAME)/
	mkdir -p $(DIST)/$(APP_NAME)/public/admin/theme
	cp -pr public/admin/theme/build $(DIST)/$(APP_NAME)/public/admin/theme/

	# remove node_modules and other stuff for dev
	rm -fr $(DIST)/$(APP_NAME)/themes/treflez/src $(DIST)/$(APP_NAME)/themes/treflez/node_modules \
	 	$(DIST)/$(APP_NAME)/themes/treflez/webpack.config.js $(DIST)/$(APP_NAME)/themes/treflez/package.json \
	 	$(DIST)/$(APP_NAME)/themes/treflez/package-lock.json $(DIST)/$(APP_NAME)/themes/treflez/postcss.config.js \
	 	$(DIST)/$(APP_NAME)/admin/theme/src $(DIST)/$(APP_NAME)/admin/theme/node_modules \
	 	$(DIST)/$(APP_NAME)/admin/theme/webpack.config.js $(DIST)/$(APP_NAME)/admin/theme/package.json \
	 	$(DIST)/$(APP_NAME)/admin/theme/package-lock.json $(DIST)/$(APP_NAME)/admin/theme/postcss.config.js

	# without these files the pages have no style and the web installer fails
	# (the installation links public/themes/treflez to themes/treflez/build)
	@for assets in 'public/admin/theme/build admin/theme/build' 'themes/treflez/build themes/treflez'; do			\
		set -- $$assets; dir="$(DEV_PATH)/$$1"; url="$$2";								\
		test -s "$$dir/manifest.json" || { echo "Missing in the archive: $$1/manifest.json"; exit 1; };			\
		sed -n 's/.*": "\([^"?]*\).*/\1/p' "$$dir/manifest.json" | while read -r asset; do				\
			file="$${asset#./}"; file="$${file#$$url/}";								\
			test -f "$$dir/$$file" || { echo "Missing in the archive: $$1/$$file"; exit 1; };			\
		done || exit 1;												\
	done


build: config $(ADMIN_MANIFEST) $(PUBLIC_MANIFEST) config_assets ## build/prepare archives for Phyxo

dist: build dist-tgz dist-zip ## create compressed archives (zip and tgz) for Phyxo

dist-tgz: config $(ADMIN_MANIFEST) $(PUBLIC_MANIFEST) config_assets ## build tgz archive for Phyxo
	cd $(DIST); \
	mkdir -p $(TARGET); \
	tar cvf - $(APP_NAME) | gzip -9 > $(TARGET)/$(APP_NAME)-$(APP_VERSION).tgz ; \
	cd ..

dist-zip: config $(ADMIN_MANIFEST) $(PUBLIC_MANIFEST) config_assets ## build zip archive for Phyxo
	cd $(DIST); \
	mkdir -p $(TARGET); \
	rm -f $(TARGET)/$(APP_NAME)-$(APP_VERSION).zip ; \
	zip -v -r9 -X $(TARGET)/$(APP_NAME)-$(APP_VERSION).zip $(APP_NAME) ; \
	cd ..

version:
	@echo $(APP_VERSION)

##
## Assets
## -----------
##

# admin theme
build-admin-assets: $(ADMIN_MANIFEST) ## build admin theme

admin_src_files := $(shell find $(ADMIN_THEME_PATH)/src -type f)

$(ADMIN_MANIFEST): $(admin_src_files) $(ADMIN_THEME_PATH)/webpack.config.js $(ADMIN_THEME_PATH)/node_modules
	cd $(ADMIN_THEME_PATH) ;		\
	npm run build ;				\
	cd -

$(ADMIN_THEME_PATH)/node_modules: $(ADMIN_THEME_PATH)/package-lock.json
	cd $(ADMIN_THEME_PATH) ;		\
	npm ci ;				\
	cd -


# public theme
build-public-assets: $(PUBLIC_MANIFEST) ## build public theme

public_src_files := $(shell find $(PUBLIC_THEME_PATH)/src -type f)

$(PUBLIC_MANIFEST): $(public_src_files) $(PUBLIC_THEME_PATH)/webpack.config.js $(PUBLIC_THEME_PATH)/node_modules
	cd $(PUBLIC_THEME_PATH) ;		\
	npm run build ;				\
	cd -

$(PUBLIC_THEME_PATH)/node_modules: $(PUBLIC_THEME_PATH)/package-lock.json
	cd $(PUBLIC_THEME_PATH) ;		\
	npm ci ;				\
	cd -

##
## Development
## -----------
##

clean: ## clean dist directory
	@rm -fr $(DIST)

behat: behat-sqlite behat-mysql behat-pgsql ## execute behat tests on the three test databases

behat-sqlite: ## execute behat tests on SQLite (BEHAT_SQLITE_URL of .env.test.local, db/phyxo_test.db by default)
	@./tools/behat.sh sqlite $(FEATURE)

behat-mysql: ## execute behat tests on MySQL (BEHAT_MYSQL_URL of .env.test.local)
	@./tools/behat.sh mysql $(FEATURE)

behat-pgsql: ## execute behat tests on PostgreSQL (BEHAT_PGSQL_URL of .env.test.local)
	@./tools/behat.sh pgsql $(FEATURE)

unit-tests: ## execute unit tests with each supported PHP version
	@for version in $(PHP_VERSIONS); do					\
		echo "==> PHPUnit (PHP $$version)";				\
		XDEBUG_MODE=off php$$version ./bin/phpunit --testdox || exit 1;	\
	done

unit-tests-coverage: ## execute unit tests with coverage
	@XDEBUG_MODE=coverage ./bin/phpunit --testdox --coverage-html=coverage

front-tests: ## execute front-end tests (Vitest)
	@cd admin/theme && npm test --silent
	@cd themes/treflez && npm test --silent

phpstan: ## static analysis with each supported PHP version
	@for version in $(PHP_VERSIONS); do					\
		echo "==> PHPStan (PHP $$version)";				\
		php$$version ./bin/phpstan analyse --no-progress || exit 1;	\
	done

lint: ## check code style (php-cs-fixer), Rector, Twig templates, translation catalogs and admin TypeScript types, without changing anything
	@$(COMPOSER) php-cs-fixer -- --dry-run --diff
	@$(COMPOSER) rector -- --dry-run
	@./bin/console lint:twig themes/treflez/template/ admin/theme/template/
# Without --locale, lint:translations reads framework.enabled_locales, which Phyxo leaves empty (languages are installed as extensions): it would check nothing.
	@./bin/console lint:translations --locale=en_GB --locale=fr_FR
	@cd admin/theme && npm run --silent typecheck

# Read before the checks run: a commit made or a file changed while they run is not marked as checked.
checks: CHECKED_HEAD := $(shell git rev-parse HEAD 2>/dev/null)
checks: CHECKED_CHANGES := $(shell git status --porcelain --untracked-files=no 2>/dev/null)
checks: lint phpstan unit-tests front-tests behat ## all the checks to pass before pushing; marks the commit as checked for the pre-push hook
	@if [ -z "$(CHECKED_HEAD)" ]; then								\
		echo "==> All checks passed";								\
	elif [ -n "$(CHECKED_CHANGES)" ] || [ -n "$$(git status --porcelain --untracked-files=no)" ]	\
		|| [ "$$(git rev-parse HEAD)" != "$(CHECKED_HEAD)" ]; then				\
		echo "==> All checks passed, but not on a commit: commit the changes and run make checks again to push it"; \
	else												\
		echo "$(CHECKED_HEAD)" > "$$(git rev-parse --git-path phyxo-checked)";			\
		echo "==> All checks passed on $$(git rev-parse --short HEAD): it can be pushed";		\
	fi

update: ## update dependencies
	@$(COMPOSER) update

help:
	@grep -E '(^[a-zA-Z0-9_-]+:.*?##.*$$)|(^##)' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "; printf "\n  \033[33mUsage:\033[0m\n    make \033[32m[target]\033[0m\n\n"}; {printf "  \033[32m%-30s\033[0m %s\n", $$1, $$2}' | sed -e 's/\[32m## /[33m/'
