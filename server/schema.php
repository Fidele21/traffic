<?php
// Tables of the dashboard. The setup page creates those that are missing and keeps existing data.
// All times (ts) are UTC in milliseconds since 1970.
declare(strict_types=1);
$rec = 'uid CHAR(32) NOT NULL PRIMARY KEY, device VARCHAR(40) NOT NULL, session VARCHAR(60) NOT NULL, ts BIGINT NOT NULL';
return [
  'counts' => ["CREATE TABLE counts ($rec, approach VARCHAR(10) NOT NULL, car INT NOT NULL, motorcycle INT NOT NULL, bus INT NOT NULL, truck INT NOT NULL, pcu DOUBLE NOT NULL)",
    'CREATE INDEX i_counts ON counts (session, ts)'],
  'decisions' => ["CREATE TABLE decisions ($rec, plan VARCHAR(10) NOT NULL, cycle_s DOUBLE NOT NULL, green1_s DOUBLE NOT NULL, green2_s DOUBLE NOT NULL, latency_ms DOUBLE NOT NULL)",
    'CREATE INDEX i_decisions ON decisions (session, ts)'],
  'sensors' => ["CREATE TABLE sensors ($rec, temp_c DOUBLE NULL, humidity DOUBLE NULL, co_rel DOUBLE NULL, no2_rel DOUBLE NULL, nh3_raw DOUBLE NULL)",
    'CREATE INDEX i_sensors ON sensors (session, ts)'],
  'health' => ["CREATE TABLE health ($rec, fps DOUBLE NULL, cpu_temp DOUBLE NULL, mem_pct DOUBLE NULL, pending INT NULL, signal1 VARCHAR(6) NULL, signal2 VARCHAR(6) NULL)",
    'CREATE INDEX i_health ON health (session, ts)', 'CREATE INDEX i_health_ts ON health (ts)'],
  'login_attempts' => ['CREATE TABLE login_attempts (ip VARCHAR(45) NOT NULL, ts BIGINT NOT NULL)',
    'CREATE INDEX i_login ON login_attempts (ip, ts)'],
  'users' => ['CREATE TABLE users (id CHAR(16) NOT NULL PRIMARY KEY, username VARCHAR(40) NOT NULL UNIQUE, full_name VARCHAR(80) NOT NULL, role VARCHAR(10) NOT NULL,
      pass_hash VARCHAR(255) NOT NULL, active INT NOT NULL, must_change INT NOT NULL, version INT NOT NULL, created_ts BIGINT NOT NULL, last_login_ts BIGINT NULL)'],
  'devices' => ['CREATE TABLE devices (name VARCHAR(40) NOT NULL PRIMARY KEY, key_hash CHAR(64) NOT NULL, active INT NOT NULL, created_ts BIGINT NOT NULL, last_seen_ts BIGINT NULL)'],
  'activity' => ['CREATE TABLE activity (id CHAR(16) NOT NULL PRIMARY KEY, ts BIGINT NOT NULL, actor VARCHAR(40) NOT NULL, action VARCHAR(160) NOT NULL)',
    'CREATE INDEX i_activity ON activity (ts)'],
];
