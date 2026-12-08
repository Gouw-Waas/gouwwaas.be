<?php

namespace App\Certificates;

use App\Models\Registration;

/**
 * The "Unieke ID" on a certificate, e.g. "SG7K2QMXV": a keyed hash (HMAC with the app key) of
 * everything printed on it. Nothing is stored: making the certificate again with the same
 * details gives the same ID, and an ID that doesn't match the printed details means the
 * certificate was changed (or wasn't made by us). Changing APP_KEY changes every ID.
 */
final class CertificateId
{
    /** Base32 without 0/O and 1/I, so the ID can be read out and typed over. */
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const LENGTH = 6;

    public static function for(Registration $registration): string
    {
        $activity = $registration->activity;

        $details = json_encode([
            'name' => $registration->name,
            'email' => $registration->email,
            'title' => $activity->title,
            'organiser' => $activity->organiserGroup?->number,
            'lead' => $activity->training_lead,
            'hours' => $activity->trainingHoursLabel(),
            'starts' => $activity->starts_at->toDateString(),
            'ends' => $activity->ends_at?->toDateString(),
            'price' => (int) $registration->amount_cents,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $hash = hash_hmac('sha256', "certificate|{$details}", (string) config('app.key'), true);

        // 5 bits per character from the start of the hash.
        $bits = '';
        foreach (str_split(substr($hash, 0, 4)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[bindec(substr($bits, $i * 5, 5))];
        }

        return "SG{$code}V";
    }
}
