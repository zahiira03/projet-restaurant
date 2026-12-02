#!/bin/sh
# Sourced by MySQL during initialization of this Compose project's empty volume.
docker_process_sql <<SQL
CREATE DATABASE IF NOT EXISTS restaurant_demo_test CHARACTER SET utf8mb4;
GRANT ALL ON restaurant_demo_test.* TO 'restaurant_demo'@'%';
SQL
