<?php
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;

/**
 * Local QR code generation (endroid/qr-code ^6). The text is encoded on this
 * server, so secrets such as 2FA provisioning URIs are never sent to a third party.
 */
class QrCode
{
    /** True when the composer dependency is installed. */
    public static function available(): bool
    {
        return class_exists(Builder::class);
    }

    /**
     * Return a base64 data: URI (PNG) for embedding directly in <img src="...">.
     */
    public static function pngDataUri(string $text, int $size = 240): string
    {
        return self::builder(new PngWriter(), $text, $size)->build()->getDataUri();
    }

    /**
     * Return raw SVG string (smaller, sharper for large sizes).
     */
    public static function svg(string $text, int $size = 240): string
    {
        return self::builder(new SvgWriter(), $text, $size)->build()->getString();
    }

    private static function builder($writer, string $text, int $size): Builder
    {
        return new Builder(
            writer: $writer,
            writerOptions: [],
            validateResult: false,
            data: $text,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 8,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
        );
    }
}
