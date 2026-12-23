<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * QR codes (chillerlan/php-qrcode, installed in docker/Dockerfile): the customer's tarjeta QR
 * (it holds only their random qr_token) and the QR of the /tarjeta page for the counter.
 */
class QrImage
{
    /** PNG bytes, big enough to print or to scan from a phone screen */
    public static function png(string $data, int $scale = 14): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => $scale,
            'quietzoneSize' => 4,
        ])))->render($data);
    }

    /** Inline <svg> markup for a page */
    public static function svg(string $data): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'quietzoneSize' => 2,
            'svgAddXmlHeader' => false,
            'connectPaths' => true,
            'drawLightModules' => false,
        ])))->render($data);
    }
}
