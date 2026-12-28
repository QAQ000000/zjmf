GRANT ALL PRIVILEGES ON `zjmf_test\_%`.* TO 'zjmf_tests'@'%';
-- Observe worker lock waits in information_schema.innodb_trx on this disposable server.
GRANT PROCESS ON *.* TO 'zjmf_tests'@'%';
