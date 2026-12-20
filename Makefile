.PHONY: deploy

deploy:
	APP_ENV=prod php bin/console cache:clear --no-interaction
