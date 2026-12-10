<?php

/**
 * DomainNormaliser
 *
 * Turns whatever an editor types ("https://www.Linear.app/pricing") into a
 * bare host ("linear.app"), so the same site is never added twice.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. normalise() - lowercase host, no protocol, www, port, path or dot at the end
 * 2. isValid()   - true when the result looks like a real domain
 * ---------------------------------------------------------
 *
 * @see App\Models\Website::queueFromDomain() - main caller
 */

namespace App\Support;

class DomainNormaliser
{
    // ──────────────────────────────────────────────
    // 1. normalise()
    // ──────────────────────────────────────────────
    // parse_url only finds a host when there is a scheme, so we add one
    // when the editor typed a bare "linear.app/pricing".
    public static function normalise(string $input): string
    {
        $value = strtolower(trim($input));

        if (! str_contains($value, '://')) {
            $value = 'http://'.$value;
        }

        $host = (string) parse_url($value, PHP_URL_HOST);
        $host = rtrim($host, '.');

        // "www." is a convention, not a different site. Other subdomains
        // (app.linear.app, docs.stripe.com) are kept: they can be real,
        // separate websites.
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        return $host;
    }

    // ──────────────────────────────────────────────
    // 2. isValid()
    // ──────────────────────────────────────────────
    // At least one dot, labels of letters, digits and hyphens, a top level
    // domain of 2+ letters. Rejects "localhost", IPs and typos like "linear".
    public static function isValid(string $domain): bool
    {
        return (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain);
    }
}
