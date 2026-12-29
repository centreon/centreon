<?php

/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

namespace CentreonLegacy\Core\Utils;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;

class Utils
{
    /** @var ContainerInterface */
    protected $services;

    /**
     * Construct.
     *
     * @param ContainerInterface $services
     */
    public function __construct(ContainerInterface $services)
    {
        $this->services = $services;
    }

    /**
     * Require configuration file.
     *
     * @param string $configurationFile
     * @param string $type
     *
     * @return array
     */
    public function requireConfiguration($configurationFile, $type = 'install')
    {
        $configuration = [];

        if ($type == 'install') {
            $module_conf = [];
            require $configurationFile;
            $configuration = $module_conf;
        } elseif ($type == 'upgrade') {
            $upgrade_conf = [];
            require $configurationFile;
            $configuration = $upgrade_conf;
        }

        return $configuration;
    }

    /**
     * @param string $fileName
     * @param array $customMacros
     * @param mixed $monitoring
     * @param ExecutedQueries|null $alreadyExecuted the leading queries executed by a previous attempt, skipped
     * @param callable(ExecutedQueries): void|null $onQueryExecuted called after each executed query
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws ExecutedQueriesChangedException when the queries already executed are no longer the leading ones
     * @throws \Exception
     */
    public function executeSqlFile(
        $fileName,
        $customMacros = [],
        $monitoring = false,
        ?ExecutedQueries $alreadyExecuted = null,
        ?callable $onQueryExecuted = null,
    ): void {
        $dbName = 'configuration_db';
        if ($monitoring) {
            $dbName = 'realtime_db';
        }
        if (! file_exists($fileName)) {
            throw new \Exception('Cannot execute sql file "' . $fileName . '" : File does not exist.');
        }

        $file = fopen($fileName, 'r');
        $str = '';
        $delimiter = ';';
        $skippedQueries = $alreadyExecuted->count ?? 0;
        $queryCount = 0;
        $checksum = '';
        while (! feof($file)) {
            $line = fgets($file);
            if (! preg_match('/^(--|#)/', $line)) {
                if (preg_match('/DELIMITER\s+(\S+)/i', $line, $matches)) {
                    $delimiter = $matches[1];
                    continue;
                }
                $pos = strrpos($line, $delimiter);
                $str .= $line;
                if ($pos !== false) {
                    $str = rtrim($this->replaceMacros($str, $customMacros));
                    if ($delimiter !== ';') {
                        $str = preg_replace('/' . preg_quote($delimiter, '/') . '$/', '', $str);
                    }
                    $checksum = hash('sha256', $checksum . $str);
                    if (++$queryCount > $skippedQueries) {
                        $this->services->get($dbName)->query($str);
                        if ($onQueryExecuted !== null) {
                            $onQueryExecuted(new ExecutedQueries($queryCount, $checksum));
                        }
                    } elseif ($queryCount === $skippedQueries && $checksum !== $alreadyExecuted?->checksum) {
                        fclose($file);

                        throw ExecutedQueriesChangedException::inFile($fileName, $skippedQueries);
                    }
                    $str = '';
                }
            }
        }
        fclose($file);

        if ($queryCount < $skippedQueries) {
            throw ExecutedQueriesChangedException::inFile($fileName, $skippedQueries);
        }
    }

    /**
     * @param string $fileName
     *
     * @throws \Exception
     */
    public function executePhpFile($fileName): void
    {
        if (! file_exists($fileName)) {
            throw new \Exception('Cannot execute php file "' . $fileName . '" : File does not exist.');
        }

        // require_once would silently skip it: a module upgrade would record a version whose script never ran in full.
        if (\in_array(realpath($fileName), get_included_files(), true)) {
            throw new \RuntimeException(\sprintf('"%s" already ran in this process: retry in a new one.', $fileName));
        }

        // init parameters to be compatible with old module upgrade scripts
        $pearDB = $this->services->get('configuration_db');
        $pearDBStorage = $this->services->get('realtime_db');
        $centreon_path = $this->services->get('configuration')->get('centreon_path');

        require_once $fileName;
    }

    /**
     * @param string $content
     * @param array $customMacros
     *
     * @return string
     */
    public function replaceMacros($content, $customMacros = [])
    {
        $macros = [
            'DB_CENTREON' => $this->services->get('configuration')->get('db'),
            'DB_CENTSTORAGE' => $this->services->get('configuration')->get('dbcstg'),
        ];

        if (count($customMacros)) {
            $macros = array_merge($macros, $customMacros);
        }

        foreach ($macros as $name => $value) {
            $value ??= '';
            $content = str_replace('@' . $name . '@', $value, $content);
        }

        return $content;
    }

    public function xmlIntoArray($path)
    {
        if (! is_file($path)) {
            throw new UnreadableXmlFileException('not a file');
        }
        if (! is_readable($path)) {
            throw new UnreadableXmlFileException('permission denied');
        }

        $useInternalErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $xml = simplexml_load_file($path);
            $error = libxml_get_errors()[0] ?? null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($useInternalErrors);
        }
        if ($xml === false) {
            throw new UnreadableXmlFileException(
                $error !== null ? trim(str_replace($path, basename($path), $error->message)) : 'cannot be loaded'
            );
        }

        return $this->objectIntoArray($xml);
    }

    /**
     * @param array|object $arrObjData
     * @param array $skippedKeys
     *
     * @return string
     */
    public function objectIntoArray($arrObjData, $skippedKeys = [])
    {
        $arrData = [];

        if (is_object($arrObjData)) {
            $arrObjData = get_object_vars($arrObjData);
        }

        if (is_array($arrObjData)) {
            foreach ($arrObjData as $index => $value) {
                if (is_object($value) || is_array($value)) {
                    $value = self::objectIntoArray($value, $skippedKeys);
                }
                if (in_array($index, $skippedKeys)) {
                    continue;
                }
                $arrData[$index] = $value;
            }
        }
        if ($arrData === []) {
            $arrData = '';
        }

        return $arrData;
    }

    /**
     * @param $endPath
     *
     * @return bool|string
     */
    public function buildPath($endPath)
    {
        return realpath(__DIR__ . '/../../../../www/' . $endPath);
    }

    /**
     * @param $password
     * @param string $algo
     *
     * @return string
     */
    public function encodePass($password, $algo = 'md5'): string
    {
        /*
         * Users passwords must be verified as md5 encrypted
         * before they can be encrypted as bcrypt.
         */
        if ($algo === 'md5') {
            return 'md5__' . md5($password);
        }

        return password_hash($password, PASSWORD_BCRYPT);
    }

    /**
     * @param $pattern
     */
    public function detectPassPattern($pattern)
    {
        $patternData = explode('__', $pattern);
        if (isset($patternData[1])) {
            return $patternData[0];
        }

        return;
    }
}
