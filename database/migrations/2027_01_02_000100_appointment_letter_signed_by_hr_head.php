<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Keystone appointment letter is now signed by HR with the HR signature image (user, 2027-01-02):
 * the signer under each signature changes from the Managing Director to Jaya Chauhan, HR Head.
 * Only that text changes; anything else HR edited in the template is kept. Letters already issued keep their text.
 */
return new class extends Migration
{
    private const NAME = 'Appointment letter – Keystone (full agreement)';

    private const MD = ["**Mr. Suryabhan Maurya**\n**(Managing Director)**", "**Mr. Suryabhan Maurya**\r\n**(Managing Director)**"];

    private const HR = ["**Jaya Chauhan**\n**HR Head**", "**Jaya Chauhan**\r\n**HR Head**"];

    public function up(): void
    {
        $this->swap(self::MD, self::HR);
    }

    public function down(): void
    {
        $this->swap(self::HR, self::MD);
    }

    private function swap(array $from, array $to): void
    {
        if (! Schema::hasTable('letter_templates')) {
            return;
        }
        foreach (DB::table('letter_templates')->where('name', self::NAME)->get() as $t) {
            $body = str_replace($from, $to, $t->body);
            if ($body !== $t->body) {
                DB::table('letter_templates')->where('id', $t->id)->update(['body' => $body, 'updated_at' => now()]);
            }
        }
    }
};
