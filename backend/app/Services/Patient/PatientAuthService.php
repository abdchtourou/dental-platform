<?php

namespace App\Services\Patient;

use App\Support\AppError;
use App\Models\Patient;
use App\Services\Auth\TokenIssuer;
use Illuminate\Support\Facades\Hash;

class PatientAuthService
{
    public function __construct(protected TokenIssuer $tokens, protected PatientProfileService $profile) {}

    /** Only these fields come from the client (never booking_blocked_until or the medical-form flag). */
    public function register(array $data): array
    {
        $patient = Patient::create([
            'full_name' => $data['full_name'],
            'age' => $data['age'],
            'gender' => $data['gender'],
            'phone' => $data['phone'],
            'email' => TokenIssuer::normalizeEmail($data['email']),
            'password' => Hash::make($data['password']),
            'heard_from' => $data['heard_from'] ?? null,
            'city' => $data['city'],
            'other_conditions_note' => $data['other_conditions_note'] ?? null,
        ]);

        return ['patient' => $this->profile->show($patient->refresh()), 'token' => $this->tokens->issue($patient, 'patient-auth')];
    }

    public function login(string $email, string $password): array
    {
        $patient = Patient::where('email', TokenIssuer::normalizeEmail($email))->first();

        if (! TokenIssuer::passwordMatches($patient, $password)) {
            throw AppError::shared('invalid_credentials', 401);
        }

        return ['patient' => $this->profile->show($patient), 'token' => $this->tokens->issue($patient, 'patient-auth')];
    }
}
