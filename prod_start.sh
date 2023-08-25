#!/bin/sh

export GTB_JAVA_PORT=8008
export APP_PORT=8004

docker compose -f docker-compose.prod.yml up -d