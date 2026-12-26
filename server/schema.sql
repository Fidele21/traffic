-- Import this file once in phpMyAdmin (select your database, then Import).
-- All times (ts) are UTC in milliseconds since 1970.
CREATE TABLE IF NOT EXISTS counts (
  uid CHAR(32) NOT NULL PRIMARY KEY, device VARCHAR(40) NOT NULL, session VARCHAR(60) NOT NULL, ts BIGINT NOT NULL,
  approach VARCHAR(10) NOT NULL, car INT NOT NULL, motorcycle INT NOT NULL, bus INT NOT NULL, truck INT NOT NULL, pcu DOUBLE NOT NULL
);
CREATE TABLE IF NOT EXISTS decisions (
  uid CHAR(32) NOT NULL PRIMARY KEY, device VARCHAR(40) NOT NULL, session VARCHAR(60) NOT NULL, ts BIGINT NOT NULL,
  plan VARCHAR(10) NOT NULL, cycle_s DOUBLE NOT NULL, green1_s DOUBLE NOT NULL, green2_s DOUBLE NOT NULL, latency_ms DOUBLE NOT NULL
);
CREATE TABLE IF NOT EXISTS sensors (
  uid CHAR(32) NOT NULL PRIMARY KEY, device VARCHAR(40) NOT NULL, session VARCHAR(60) NOT NULL, ts BIGINT NOT NULL,
  temp_c DOUBLE NULL, humidity DOUBLE NULL, co_rel DOUBLE NULL, no2_rel DOUBLE NULL, nh3_raw DOUBLE NULL
);
CREATE TABLE IF NOT EXISTS health (
  uid CHAR(32) NOT NULL PRIMARY KEY, device VARCHAR(40) NOT NULL, session VARCHAR(60) NOT NULL, ts BIGINT NOT NULL,
  fps DOUBLE NULL, cpu_temp DOUBLE NULL, mem_pct DOUBLE NULL, pending INT NULL, signal1 VARCHAR(6) NULL, signal2 VARCHAR(6) NULL
);
CREATE TABLE IF NOT EXISTS login_attempts (ip VARCHAR(45) NOT NULL, ts BIGINT NOT NULL);
CREATE INDEX i_counts ON counts (session, ts);
CREATE INDEX i_decisions ON decisions (session, ts);
CREATE INDEX i_sensors ON sensors (session, ts);
CREATE INDEX i_health ON health (session, ts);
CREATE INDEX i_health_ts ON health (ts);
CREATE INDEX i_login ON login_attempts (ip, ts);
