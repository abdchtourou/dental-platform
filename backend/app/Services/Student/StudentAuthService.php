<?php

namespace App\Services\Student;

use App\Support\AppError;
use App\Models\Student;
use App\Services\Auth\TokenIssuer;
use Illuminate\Support\Facades\Hash;

class StudentAuthService
{
    public function __construct(protected TokenIssuer $tokens) {}

    /** Only these fields come from the client; status fields always start at their defaults. */
    public function register(array $data): array
    {
        $student = Student::create([
            'full_name' => $data['full_name'],
            'university_number' => $data['university_number'],
            'university_id' => $data['university_id'],
            'academic_year' => $data['academic_year'],
            'phone' => $data['phone'],
            'email' => TokenIssuer::normalizeEmail($data['email']),
            'password' => Hash::make($data['password']),
            'heard_from' => $data['heard_from'] ?? null,
        ]);

        return ['student' => $this->present($student->refresh()), 'token' => $this->tokens->issue($student, 'student-auth')];
    }

    public function login(string $email, string $password): array
    {
        $student = Student::where('email', TokenIssuer::normalizeEmail($email))->first();

        if (! TokenIssuer::passwordMatches($student, $password)) {
            throw AppError::shared('invalid_credentials', 401);
        }

        return ['student' => $this->present($student), 'token' => $this->tokens->issue($student, 'student-auth')];
    }

    /** The student's own profile. No password, device id or attempt counters. */
    public function present(Student $student): array
    {
        $student->loadMissing('university:id,name,city');

        return [
            'id' => $student->id,
            'full_name' => $student->full_name,
            'email' => $student->email,
            'phone' => $student->phone,
            'university' => $student->university?->only(['id', 'name', 'city']),
            'academic_year' => $student->academic_year,
            'academic_year_label' => $student->academic_year_label,
            'university_number' => $student->university_number,
            'eligibility_status' => $student->eligibility_status,
            'rejection_reason' => $student->rejection_reason,
            'card_visibility' => (bool) $student->card_visibility,
            'frozen_until' => $student->frozen_until?->isFuture() ? $student->frozen_until : null,
            'created_at' => $student->created_at,
        ];
    }
}
