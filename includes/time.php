<?php
declare(strict_types=1);

function venueNow(?DateTimeImmutable $instant = null): DateTimeImmutable
{
    return ($instant ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Kolkata'));
}

function utcSql(DateTimeImmutable $instant): string
{
    return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function utcInstant(string $timestamp): DateTimeImmutable
{
    return new DateTimeImmutable($timestamp, new DateTimeZone('UTC'));
}

function displayIst(?string $timestamp): ?string
{
    return $timestamp === null ? null : venueNow(utcInstant($timestamp))->format('d M Y, H:i:s') . ' IST';
}

/** Convert one venue calendar day to a half-open UTC range. */
function venueDayUtc(string $date): array
{
    $start = new DateTimeImmutable($date . ' 00:00:00', new DateTimeZone('Asia/Kolkata'));
    return [utcSql($start), utcSql($start->modify('+1 day'))];
}
