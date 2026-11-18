<?php
declare(strict_types=1);

namespace TestApp\Support;

use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * Fake uploaded file stub.
 */
class FakeUploadedFile implements UploadedFileInterface
{
    /**
     * Create a new fake file.
     *
     * @param string $name Client file name
     * @param int $size Size in bytes
     * @param int $error Upload error
     */
    public function __construct(
        protected string $name = 'avatar.pdf',
        protected int $size = 102400,
        protected int $error = UPLOAD_ERR_OK,
    ) {
    }

    /**
     * Create a fake file.
     *
     * @param string $name Client file name
     * @param int $sizeKb Size in kilobytes
     * @return static
     */
    public static function fake(string $name = 'avatar.pdf', int $sizeKb = 100): static
    {
        return new static($name, $sizeKb * 1024);
    }

    /**
     * Get the stream.
     *
     * @return \Psr\Http\Message\StreamInterface
     */
    public function getStream(): StreamInterface
    {
        throw new RuntimeException('Not implemented.');
    }

    /**
     * Move the file.
     *
     * @param string $targetPath Target path
     * @return void
     */
    public function moveTo(string $targetPath): void
    {
    }

    /**
     * Get the file size.
     *
     * @return int|null
     */
    public function getSize(): ?int
    {
        return $this->size;
    }

    /**
     * Get the upload error.
     *
     * @return int
     */
    public function getError(): int
    {
        return $this->error;
    }

    /**
     * Get the client file name.
     *
     * @return string|null
     */
    public function getClientFilename(): ?string
    {
        return $this->name;
    }

    /**
     * Get the client media type.
     *
     * @return string|null
     */
    public function getClientMediaType(): ?string
    {
        return 'application/pdf';
    }
}
