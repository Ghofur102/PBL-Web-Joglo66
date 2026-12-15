<?php

namespace App\Http\Requests\Tenant\Booking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTenantBookingRequest extends FormRequest
{
    private const UNSAFE_TEXT_PATTERN = '/<\s*script\b|<\?php|\bdrop\s+table\b|\bdelete\s+from\b|\bdelete\s+table\b|\btruncate\s+table\b|\binsert\s+into\b|\bupdate\s+[a-z_][a-z0-9_]*\s+set\b|\bselect\s+.+\s+from\b/i';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'field_id' => ['required', 'exists:mysql_joglo66_app.fields,id'],
            'team_name' => ['required', 'string', 'max:50', $this->rejectUnsafeRule('Nama tim tidak valid.')],
            'notes' => ['nullable', 'string', $this->rejectUnsafeRule('Catatan tidak valid.')],
            'booking_data' => ['required', 'json'],
            'payment_type' => ['required', 'in:down payment,final payment'],
            'refund_terms_accepted' => ['required', 'accepted'],
        ];
    }

    private function rejectUnsafeRule(string $message): \Closure
    {
        return function ($attribute, $value, $fail) use ($message): void {
            if (is_string($value) && preg_match(self::UNSAFE_TEXT_PATTERN, $value) === 1) {
                $fail($message);
            }
        };
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $raw = $this->input('booking_data');
            if (! is_string($raw)) {
                return;
            }

            $decoded = json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return;
            }

            if (! is_array($decoded) || $decoded === []) {
                $validator->errors()->add('booking_data', 'Slot lapangan tidak valid.');

                return;
            }

            foreach ($decoded as $date => $slots) {
                if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || ! is_array($slots) || $slots === []) {
                    $validator->errors()->add('booking_data', 'Slot lapangan tidak valid.');

                    return;
                }

                foreach ($slots as $slot) {
                    if (! is_array($slot) || ! isset($slot['jam'], $slot['jam_akhir']) || ! is_string($slot['jam']) || ! is_string($slot['jam_akhir'])) {
                        $validator->errors()->add('booking_data', 'Slot lapangan tidak valid.');

                        return;
                    }
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'refund_terms_accepted.required' => 'Anda harus menyetujui syarat dan ketentuan refund sebelum melanjutkan.',
            'refund_terms_accepted.accepted' => 'Anda harus menyetujui syarat dan ketentuan refund sebelum melanjutkan.',
        ];
    }
}
