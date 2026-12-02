# Magekwik FitCheck image. Build the PHAR first: composer build:phar
FROM php:8.3-cli-alpine

RUN apk add --no-cache git \
    && git config --system --add safe.directory '*'

COPY build/magekwik-fitcheck.phar /usr/local/bin/magekwik-fitcheck
RUN chmod +x /usr/local/bin/magekwik-fitcheck \
    && ln -s /usr/local/bin/magekwik-fitcheck /usr/local/bin/fitcheck

WORKDIR /app
ENTRYPOINT ["magekwik-fitcheck"]
CMD ["scan"]
