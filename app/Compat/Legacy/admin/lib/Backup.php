<?php

namespace app\admin\lib;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use ZipArchive;

class Backup
{
	private string $path;

	public function __construct(?string $path = null, private ?string $database = null)
	{
		$this->path = rtrim($path ?? DATABASE_DOWN_PATH, "/\\") . DIRECTORY_SEPARATOR;
	}

	public function backupAll(): string|false
	{
		$connection = DB::connection();
		if (!in_array($connection->getDriverName(), ["mysql", "mariadb"], true)) {
			throw new RuntimeException("数据库备份仅支持 MySQL 连接");
		}
		if ($this->database !== null && $this->database !== $connection->getDatabaseName()) {
			throw new RuntimeException("备份数据库与当前连接不一致");
		}

		$pdo = $connection->getPdo();
		$tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
		if ($tables === []) {
			return false;
		}
		if (!is_dir($this->path) && !mkdir($this->path, 0700, true) && !is_dir($this->path)) {
			throw new RuntimeException("无法创建数据库备份目录");
		}

		$name = "backup_" . date("YmdHis") . "_" . bin2hex(random_bytes(6));
		$sqlName = $name . ".sql";
		$sqlPath = $this->path . $sqlName . ".tmp";
		$temporaryZip = $this->path . $name . ".zip.tmp";
		$filename = $name . ".zip";
		try {
			$connection->transaction(fn () => $this->writeDump($pdo, $tables, $sqlPath));
			$zip = new ZipArchive();
			if ($zip->open($temporaryZip, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
				throw new RuntimeException("无法创建数据库备份压缩包");
			}
			$added = $this->addFileToZip($sqlPath, $sqlName, $zip);
			if (!$zip->close() || !$added || !is_file($temporaryZip)) {
				throw new RuntimeException("无法写入数据库备份压缩包");
			}
			if (!chmod($temporaryZip, 0600) || !rename($temporaryZip, $this->pathTo($filename))) {
				throw new RuntimeException("无法保存数据库备份压缩包");
			}
			return $filename;
		} finally {
			foreach ([$sqlPath, $temporaryZip] as $temporaryFile) {
				if (is_file($temporaryFile)) {
					unlink($temporaryFile);
				}
			}
		}
	}

	public function pathTo(string $filename): string
	{
		return $this->path . $filename;
	}

	public function addFileToZip($path, $prix_name, $zip)
	{
		return $zip->addFile($path, $prix_name);
	}

	public function unlinkDir($move_zip_dir)
	{
		if (is_dir($move_zip_dir)) {
			$handle = opendir($move_zip_dir);
			while (($file = readdir($handle)) !== false) {
				if ($file != "." && $file != "..") {
					$dir = $move_zip_dir . "/" . $file;
					is_dir($dir) ? $this->unlinkDir($dir) : unlink($dir);
				}
			}
			closedir($handle);
			rmdir($move_zip_dir);
		}
	}

	public function getFileInfo()
	{
		$files = [];
		if (is_dir($this->path)) {
			foreach (new \FilesystemIterator($this->path) as $file) {
				$files[] = [
					"name" => $file->getFilename(),
					"size" => ceil($file->getSize() / 1024),
					"time" => date("Y-m-d H:i:s", $file->getMTime()),
					"path" => $file->getPathname(),
				];
			}
		}
		return $files;
	}

	private function writeDump(PDO $pdo, array $tables, string $path): void
	{
		[$mode, $charset] = $pdo->query("SELECT @@SESSION.sql_mode, @@SESSION.character_set_connection")->fetch(PDO::FETCH_NUM);
		$mode = trim($mode . ",NO_AUTO_VALUE_ON_ZERO", ",");
		$stream = fopen($path, "xb");
		if ($stream === false) {
			throw new RuntimeException("无法创建数据库备份文件");
		}
		try {
			if (!chmod($path, 0600)) {
				throw new RuntimeException("无法设置数据库备份文件权限");
			}
			$this->write($stream, "SET NAMES " . $pdo->quote($charset) . ";\r\nSET @OLD_SQL_MODE=@@SESSION.sql_mode;\r\n");
			$this->write($stream, "SET SESSION sql_mode=" . $pdo->quote($mode) . ";\r\n");
			$this->write($stream, "SET @OLD_FOREIGN_KEY_CHECKS=@@SESSION.foreign_key_checks;\r\nSET FOREIGN_KEY_CHECKS=0;\r\n");
			foreach ($tables as $table) {
				$this->writeTable($pdo, $stream, $table);
			}
			$this->write($stream, "SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;\r\nSET SESSION sql_mode=@OLD_SQL_MODE;\r\n");
		} finally {
			fclose($stream);
		}
	}

	private function writeTable(PDO $pdo, $stream, string $table): void
	{
		$tableSql = $this->identifier($table);
		$structure = $pdo->query("SHOW CREATE TABLE " . $tableSql)->fetch(PDO::FETCH_NUM);
		$this->write($stream, "\r\nDROP TABLE IF EXISTS " . $tableSql . ";\r\n" . $structure[1] . ";\r\n");

		$columnNames = [];
		$binaryColumns = [];
		foreach ($pdo->query("SHOW FULL COLUMNS FROM " . $tableSql)->fetchAll(PDO::FETCH_ASSOC) as $column) {
			if (preg_match('/\b(?:VIRTUAL|STORED) GENERATED\b/', $column["Extra"])) {
				continue;
			}
			$columnNames[] = $this->identifier($column["Field"]);
			$binaryColumns[] = preg_match('/^(?:binary|varbinary|tinyblob|blob|mediumblob|longblob|geometry|point|linestring|polygon|multipoint|multilinestring|multipolygon|geometrycollection)\b/i', $column["Type"]) === 1;
		}

		$columns = implode(", ", $columnNames);
		$buffered = $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
		$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
		$rows = null;
		try {
			$rows = $pdo->query("SELECT " . $columns . " FROM " . $tableSql);
			while (($row = $rows->fetch(PDO::FETCH_NUM)) !== false) {
				$values = [];
				foreach ($row as $index => $value) {
					$values[] = match (true) {
						$value === null => "NULL",
						$binaryColumns[$index] => "X'" . bin2hex($value) . "'",
						is_int($value) => (string) $value,
						is_float($value) => json_encode($value, JSON_THROW_ON_ERROR),
						default => $pdo->quote($value),
					};
				}
				$this->write($stream, "INSERT INTO " . $tableSql . " (" . $columns . ") VALUES (" . implode(", ", $values) . ");\r\n");
			}
		} finally {
			try {
				$rows?->closeCursor();
			} finally {
				$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
			}
		}
	}

	private function identifier(string $name): string
	{
		return "`" . str_replace("`", "``", $name) . "`";
	}

	private function write($stream, string $data): void
	{
		if (fwrite($stream, $data) !== strlen($data)) {
			throw new RuntimeException("无法写入数据库备份文件");
		}
	}
}
