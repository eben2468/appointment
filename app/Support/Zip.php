<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Minimal ZIP writer (store and deflate methods).
 *
 * The PHP `zip` extension is not enabled on this server, so the archive is
 * assembled by hand. That is what lets App\Support\Xlsx emit a genuine .xlsx
 * workbook rather than falling back to CSV.
 */
final class Zip
{
    /** @var array<int, array{name:string,offset:int,crc:int,compressed:int,raw:int,method:int,modified:int}> */
    private array $entries = [];
    private string $buffer = '';

    public function add(string $name, string $contents): void
    {
        $name     = str_replace('\\', '/', ltrim($name, '/'));
        $crc      = crc32($contents);
        $rawSize  = strlen($contents);
        $modified = time();

        // Deflate when it helps and the function is available; otherwise store.
        $method = 0;
        $data   = $contents;

        if (function_exists('gzdeflate') && $rawSize > 128) {
            $deflated = @gzdeflate($contents, 6);
            if ($deflated !== false && strlen($deflated) < $rawSize) {
                $method = 8;
                $data   = $deflated;
            }
        }

        $offset = strlen($this->buffer);

        $this->buffer .= "\x50\x4b\x03\x04";                       // local file header signature
        $this->buffer .= pack('v', $method === 8 ? 20 : 10);        // version needed
        $this->buffer .= pack('v', 0);                              // flags
        $this->buffer .= pack('v', $method);                        // compression method
        $this->buffer .= pack('V', self::dosTime($modified));       // mod time + date
        $this->buffer .= pack('V', $crc);
        $this->buffer .= pack('V', strlen($data));                  // compressed size
        $this->buffer .= pack('V', $rawSize);                       // uncompressed size
        $this->buffer .= pack('v', strlen($name));
        $this->buffer .= pack('v', 0);                              // extra field length
        $this->buffer .= $name;
        $this->buffer .= $data;

        $this->entries[] = [
            'name'       => $name,
            'offset'     => $offset,
            'crc'        => $crc,
            'compressed' => strlen($data),
            'raw'        => $rawSize,
            'method'     => $method,
            'modified'   => $modified,
        ];
    }

    public function output(): string
    {
        $central = '';

        foreach ($this->entries as $entry) {
            $central .= "\x50\x4b\x01\x02";                              // central directory signature
            $central .= pack('v', 0x0314);                                // version made by (UNIX)
            $central .= pack('v', $entry['method'] === 8 ? 20 : 10);      // version needed
            $central .= pack('v', 0);                                     // flags
            $central .= pack('v', $entry['method']);
            $central .= pack('V', self::dosTime($entry['modified']));
            $central .= pack('V', $entry['crc']);
            $central .= pack('V', $entry['compressed']);
            $central .= pack('V', $entry['raw']);
            $central .= pack('v', strlen($entry['name']));
            $central .= pack('v', 0);                                     // extra
            $central .= pack('v', 0);                                     // comment
            $central .= pack('v', 0);                                     // disk number
            $central .= pack('v', 0);                                     // internal attributes
            $central .= pack('V', 0x81a40000);                            // external attributes (0644)
            $central .= pack('V', $entry['offset']);
            $central .= $entry['name'];
        }

        $eocd  = "\x50\x4b\x05\x06";
        $eocd .= pack('v', 0);                          // this disk
        $eocd .= pack('v', 0);                          // disk with central directory
        $eocd .= pack('v', count($this->entries));
        $eocd .= pack('v', count($this->entries));
        $eocd .= pack('V', strlen($central));
        $eocd .= pack('V', strlen($this->buffer));
        $eocd .= pack('v', 0);                          // comment length

        return $this->buffer . $central . $eocd;
    }

    private static function dosTime(int $timestamp): int
    {
        $parts = getdate($timestamp);

        if ($parts['year'] < 1980) {
            return (1 << 21) | (1 << 16);
        }

        return (($parts['year'] - 1980) << 25)
            | ($parts['mon'] << 21)
            | ($parts['mday'] << 16)
            | ($parts['hours'] << 11)
            | ($parts['minutes'] << 5)
            | intdiv($parts['seconds'], 2);
    }
}
