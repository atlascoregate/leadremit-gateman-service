#!/bin/sh

export FORWARD_DB_PORT=5434
export APP_PORT=8004
export GTB_JAVA_PORT=8008

./vendor/bin/sail up -d