<?php

namespace App\Services\Patient;

use App\Models\MedicalCondition;
use App\Models\Patient;
use Illuminate\Support\Facades\DB;

class PatientProfileService
{
    public function medicalConditions(): array
    {
        return ['data' => MedicalCondition::orderBy('id')->get(['id', 'name'])->map->only(['id', 'name'])->values()->all()];
    }

    public function show(Patient $patient): array
    {
        $patient->loadMissing(['medicalConditions' => fn ($q) => $q->orderBy('medical_conditions.id')]);

        return [
            'id' => $patient->id,
            'full_name' => $patient->full_name,
            'age' => (int) $patient->age,
            'gender' => $patient->gender,
            'phone' => $patient->phone,
            'email' => $patient->email, // read-only here
            'city' => $patient->city,
            'conditions' => $patient->medicalConditions->map(fn (MedicalCondition $c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'other_conditions_note' => $patient->other_conditions_note,
            'medical_profile_completed' => $patient->medical_profile_completed_at !== null,
            'medical_profile_completed_at' => $patient->medical_profile_completed_at,
        ];
    }

    /**
     * Replaces the profile and the medical form. `condition_ids` is always present
     * (an empty list means "no conditions"), so submitting this form completes the
     * medical profile, which the booking flow will require.
     */
    public function update(Patient $patient, array $data): array
    {
        DB::transaction(function () use ($patient, $data) {
            $patient->fill([
                'full_name' => $data['full_name'],
                'age' => $data['age'],
                'gender' => $data['gender'],
                'phone' => $data['phone'],
                'city' => $data['city'],
            ]);
            // Optional: left unchanged when the key is absent, cleared when sent as null/"".
            if (array_key_exists('other_conditions_note', $data)) {
                $patient->other_conditions_note = ($data['other_conditions_note'] ?? '') === '' ? null : $data['other_conditions_note'];
            }
            if ($patient->medical_profile_completed_at === null) {
                $patient->medical_profile_completed_at = now();
            }
            $patient->save();

            $patient->medicalConditions()->sync(array_values(array_unique(array_map('intval', $data['condition_ids']))));
        });

        return $this->show($patient->unsetRelation('medicalConditions'));
    }
}
