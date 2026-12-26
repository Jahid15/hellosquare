<?php

namespace HelloSquare\Addons\PrintPack;

/**
 * More invoice and sticker designs, in the core's PrintDesigns row format:
 * [key, name, about, width mm, height mm (null = grows), rows per sheet, one row per unit].
 * Views: resources/views/designs/<key>.blade.php ("print-pack::designs.<key>").
 */
final class Designs
{
    private const IN = 25.4;

    /** @return list<array{0: string, 1: string, 2: string, 3: float, 4: float|null, 5: int|null, 6?: bool}> */
    public static function rows(): array
    {
        $in = self::IN;

        return [
            ['invoice-3', 'Invoice 3', 'Half page: sender panel, barcode and a big phone number', 200, 148, 6],
            ['invoice-4', 'Invoice 4', 'Order and shipping notes beside a contact card', 210, 297, 14],
            ['invoice-6', 'Invoice 6', 'Half page with the shipping note across the foot', 200, 148, 5],
            ['invoice-7', 'Invoice 7', 'Centred barcode with item count, courier and tracking', 210, 297, 12],
            ['invoice-8', 'Invoice 8', 'Logo, barcode and three columns; SKU under each item', 200, 180, 7],
            ['invoice-9', 'Invoice 9', 'Large logo with the order note and your footer line', 200, 180, 6],
            ['invoice-10', 'Invoice 10', 'Bordered bill-to card, product photos, note boxes', 210, 297, 8],
            ['invoice-11', 'Invoice 11', 'Three-part head with centred logo and product photos', 210, 297, 9],
            ['invoice-12', 'Invoice 12', 'Full invoice with a tear-off customer receipt', 210, 297, 8],
            ['invoice-14', 'Invoice 14', 'A5 landscape showing the crossed-out regular price', 210, 148, 5],
            ['invoice-15', 'Invoice 15', 'Long courier label: products on one line, two barcodes', round(7.8 * $in, 1), round(2.6 * $in, 1), null],
            ['sticker-1', 'Sticker 1', 'Small: parcel ID, customer, COD badge and SKUs', 2 * $in, 3 * $in, null],
            ['sticker-4', 'Sticker 4', 'Parcel band, striped product table, boxed order note', 3 * $in, 4 * $in, 6],
            ['sticker-5', 'Sticker 5', 'No barcode: oversized parcel ID and shipping note', 3 * $in, 4 * $in, 6],
            ['sticker-8', 'Sticker 8', 'Four products per label, continues on the next', 70, 88, 4],
            ['sticker-9', 'Sticker 9', 'SKU-led product rows with totals and shipping note', 50, 75, 4],
            ['sticker-11', 'Sticker 11', '3-inch roll, grows with the order', 3 * $in, null, null],
            ['sticker-12', 'Sticker 12', 'Framed, boxed barcodes and a rounded COD band', 50, 74, null],
            ['sticker-15', 'Sticker 15', '3-inch roll with the order note', 3 * $in, null, null],
            ['sticker-16', 'Sticker 16', 'Square picking label, one row per unit', 3 * $in, 3 * $in, 5, true],
            ['sticker-17', 'Sticker 17', 'Tiny: barcode and COD amount only', 38, 25, null],
            ['sticker-18', 'Sticker 18', 'Heavy frame, parcel band, product table, unit count', 3 * $in, 4 * $in, 7],
            ['sticker-19', 'Sticker 19', 'Small: shop, phone, product names, parcel barcode', 45, 35, null],
            ['sticker-20', 'Sticker 20', 'Name band, both barcodes, COD band and order note', 75, 100, 5],
            ['sticker-21', 'Sticker 21', 'Tracking QR, rounded COD band, courier barcode', 50, 75, null],
            ['sticker-22', 'Sticker 22', 'Products and quantity only, no prices', 70, 88, 8],
        ];
    }
}
