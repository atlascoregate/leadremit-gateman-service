#!/bin/sh

export FORWARD_DB_PORT=5434
export APP_PORT=8004

./vendor/bin/sail up -d