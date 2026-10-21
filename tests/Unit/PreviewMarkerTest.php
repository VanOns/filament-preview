<?php

use VanOns\FilamentPreview\Support\PreviewMarker;

it('derives a stable id from a state path', function () {
    expect(PreviewMarker::id('data.title'))
        ->toBe(PreviewMarker::id('data.title'))
        ->toHaveLength(8)
        ->not->toBe(PreviewMarker::id('data.intro'));
});

it('encodes an id as invisible characters only', function () {
    $marker = PreviewMarker::encode(PreviewMarker::id('data.title'));

    expect($marker)
        ->toStartWith(PreviewMarker::START)
        ->toEndWith(PreviewMarker::END)
        ->and(mb_strlen($marker))->toBe(18)
        ->and(preg_replace('/[\x{200C}\x{200D}\x{2060}\x{FEFF}\x{2062}\x{2063}]/u', '', $marker))->toBe('');
});

it('encodes every hex digit as two base-4 digits', function () {
    $digits = PreviewMarker::DIGITS;

    expect(PreviewMarker::encode('0f'))
        ->toBe(PreviewMarker::START . $digits[0] . $digits[0] . $digits[3] . $digits[3] . PreviewMarker::END);
});

it('strips markers from a value', function () {
    $value = 'Hello' . PreviewMarker::encode('1234abcd') . ' world' . PreviewMarker::encode('deadbeef');

    expect(PreviewMarker::strip($value))->toBe('Hello world');
});

it('encodes entry markers with their own start character', function () {
    expect(PreviewMarker::encodeEntry('1234abcd'))
        ->toStartWith(PreviewMarker::ENTRY_START)
        ->toEndWith(PreviewMarker::END)
        ->and(PreviewMarker::strip('Title' . PreviewMarker::encodeEntry('1234abcd')))->toBe('Title');
});
