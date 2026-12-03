# MageKwik FitCheck image. Build the PHAR first: composer build:phar
# Runs as root (GitHub Docker actions require the default user).
FROM php:8.3-cli-alpine

RUN apk add --no-cache git \
    && git config --system --add safe.directory '*'

COPY build/magekwik-fitcheck.phar /usr/local/bin/magekwik-fitcheck
COPY docker/fitcheck-ci /usr/local/bin/fitcheck-ci
RUN chmod +x /usr/local/bin/magekwik-fitcheck /usr/local/bin/fitcheck-ci \
    && ln -s /usr/local/bin/magekwik-fitcheck /usr/local/bin/fitcheck

WORKDIR /app
ENTRYPOINT ["magekwik-fitcheck"]
CMD ["scan"]
