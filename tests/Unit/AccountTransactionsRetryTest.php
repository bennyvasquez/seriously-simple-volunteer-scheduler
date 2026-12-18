<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Account and role changes retry after a database deadlock (issue #5). Tests run inside RefreshDatabase's transaction and Laravel only retries the outermost one, so a real retry can't run in a test: this reads the source instead, so a new account transaction can't leave the retry off.
 */
class AccountTransactionsRetryTest extends TestCase
{
    public function test_every_account_transaction_retries_after_a_deadlock(): void
    {
        $root = dirname(__DIR__, 2);
        // Controllers that wrap account actions in their own transaction are listed too: Laravel only retries the outermost one.
        $files = [
            ...glob($root.'/app/Actions/Accounts/*.php'),
            $root.'/app/Actions/Fortify/ResetUserPassword.php',
            $root.'/app/Actions/Fortify/UpdateUserPassword.php',
            $root.'/app/Http/Controllers/People/InviteController.php',
            $root.'/app/Http/Controllers/Auth/InitialPasswordController.php',
        ];
        $found = 0;

        foreach ($files as $file) {
            $source = file_get_contents($file);
            $offset = 0;

            while (($start = strpos($source, 'DB::transaction(', $offset)) !== false) {
                $found++;
                $end = $this->closingParenthesis($source, $start + strlen('DB::transaction'));
                $call = substr($source, $start, $end - $start + 1);
                $line = substr_count(substr($source, 0, $start), "\n") + 1;

                $this->assertMatchesRegularExpression('/,\s*Deadlocks::RETRIES\s*\)$/', $call, basename($file).':'.$line.' needs Deadlocks::RETRIES as its second argument.');
                $offset = $end;
            }
        }

        $this->assertGreaterThan(10, $found);
    }

    private function closingParenthesis(string $source, int $open): int
    {
        $depth = 0;

        for ($i = $open, $length = strlen($source); $i < $length; $i++) {
            if ($source[$i] === '(') {
                $depth++;
            } elseif ($source[$i] === ')' && --$depth === 0) {
                return $i;
            }
        }

        $this->fail('Unbalanced parentheses.');
    }
}
