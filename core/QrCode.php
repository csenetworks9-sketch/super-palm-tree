<?php
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;

class QrCode
{
    /**
     * Return a base64 data: URI (PNG) for embedding directly in <img src="...">.
     */
    public static function pngDataUri(string $text, int $size = 240): string
    {
        $result = (new Builder())->build(
            writer: new PngWriter(),
            writerOptions: [],
            validateResult: false,
            data: $text,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 8,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
        );
        return $result->getDataUri();
    }

    /**
     * Return raw SVG string (smaller, sharper for large sizes).
     */
    public static function svg(string $text, int $size = 240): string
    {
        $result = (new Builder())->build(
            writer: new SvgWriter(),
            writerOptions: [],
            validateResult: false,
            data: $text,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 8,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
        );
        return $result->getString();
    }
}
