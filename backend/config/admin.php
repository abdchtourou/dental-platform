<?php

return [
    /*
    | Admin MFA (TOTP, RFC 6238). docs/mfa.md
    | mfa_enforced: super_admin and auditor must use MFA (support may). Default true;
    | set ADMIN_MFA_ENFORCED=false only in local development.
    */
    'mfa_enforced' => (bool) env('ADMIN_MFA_ENFORCED', true),
    'mfa_required_roles' => ['super_admin', 'auditor'],
    'mfa_issuer' => env('ADMIN_MFA_ISSUER', 'Dental Platform'),
    'mfa_period_seconds' => 30,
    'mfa_window' => 1,                  // accept the previous, current and next 30-second step
    'mfa_challenge_ttl_seconds' => 300, // second login step must happen within 5 minutes
    'mfa_max_failed_codes' => 5,        // wrong codes per challenge before it is locked
    'mfa_recovery_codes' => 10,
    'mfa_setup_token_ttl_minutes' => 30, // restricted token for an admin who must set up MFA
];
