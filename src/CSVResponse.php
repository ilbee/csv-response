<?php

namespace Ilbee\CSVResponse;

use Symfony\Component\HttpFoundation\Response;

class CSVResponse extends Response implements CSVResponseInterface
{
    use CSVResponseTrait;

    /**
     * @param iterable|callable $data
     */
    public function __construct(
        $data,
        ?string $fileName = null,
        ?string $separator = self::SEMICOLON,
        bool $addBom = false,
        string $dateFormat = 'Y-m-d H:i:s',
        bool $includeHeaders = true,
        bool $sanitizeFormulas = true,
        ?int $maxRows = null
    ) {
        parent::__construct();

        $this->initCSVProperties($fileName, $separator, $dateFormat, $sanitizeFormulas);

        $fp = fopen('php://temp', 'w+');
        if ($addBom) {
            $this->write($fp, "\xEF\xBB\xBF");
        }
        $this->writeCSV($fp, $this->resolveData($data), $includeHeaders, $maxRows);
        $length = ftell($fp);
        rewind($fp);
        $content = stream_get_contents($fp);
        fclose($fp);

        // php://temp moves to a file above 2 MB: part of the data can be lost if the disk is full.
        if ($content === false || strlen($content) !== $length) {
            throw new \RuntimeException('Unable to read back the CSV data.');
        }
        $this->setContent($content);

        $this->setCSVHeaders();
    }
}
