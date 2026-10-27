<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ValidationMessagesTest extends TestCase
{
    public function test_validation_errors_use_clear_indonesian_messages_and_field_names(): void
    {
        $validator = Validator::make([], [
            'email' => ['required', 'email'],
            'items.0.id_barang' => ['required'],
        ]);

        $this->assertSame(
            'Email wajib diisi.',
            $validator->errors()->first('email'),
        );
        $this->assertSame(
            'ID barang wajib diisi.',
            $validator->errors()->first('items.0.id_barang'),
        );
    }

    public function test_invalid_email_message_is_clear_and_localized(): void
    {
        $validator = Validator::make(['email' => 'not-an-email'], [
            'email' => ['email'],
        ]);

        $this->assertSame(
            'Alamat email tidak valid.',
            $validator->errors()->first('email'),
        );
    }

    public function test_authentication_failure_message_is_localized(): void
    {
        $this->assertSame(
            'Email atau kata sandi salah. Periksa kembali lalu coba lagi.',
            trans('auth.failed'),
        );
    }
}
