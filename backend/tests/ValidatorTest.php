<?php

declare(strict_types=1);

namespace Tests;

use App\Http\HttpException;
use App\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testValidTaskIsNormalisedAndUnknownFieldsDropped(): void
    {
        $out = Validator::task([
            'title'       => '  Write tests  ',
            'description' => '   ',
            'status'      => 'in-progress',
            'priority'    => 'high',
            'due_date'    => '2026-12-31',
            'is_admin'    => true,          // mass-assignment attempt
        ]);

        self::assertSame([
            'title'       => 'Write tests',
            'description' => null,
            'status'      => 'in-progress',
            'priority'    => 'high',
            'due_date'    => '2026-12-31',
        ], $out);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidTasks(): iterable
    {
        yield 'missing title'    => [[], 'title'];
        yield 'blank title'      => [['title' => '   '], 'title'];
        yield 'long title'       => [['title' => str_repeat('a', 201)], 'title'];
        yield 'bad status'       => [['title' => 'x', 'status' => 'started'], 'status'];
        yield 'bad priority'     => [['title' => 'x', 'priority' => 'urgent'], 'priority'];
        yield 'impossible date'  => [['title' => 'x', 'due_date' => '2026-02-30'], 'due_date'];
        yield 'wrong date format'=> [['title' => 'x', 'due_date' => '31/12/2026'], 'due_date'];
        yield 'non-numeric owner'=> [['title' => 'x', 'user_id' => 'abc'], 'user_id'];
        yield 'status not string'=> [['title' => 'x', 'status' => ['todo']], 'status'];
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('invalidTasks')]
    public function testInvalidTaskIsRejectedWith422(array $input, string $field): void
    {
        try {
            Validator::task($input);
            self::fail('Expected validation to fail');
        } catch (HttpException $e) {
            self::assertSame(422, $e->status);
            self::assertArrayHasKey($field, $e->details);
        }
    }

    public function testPartialUpdateOnlyValidatesPresentFields(): void
    {
        self::assertSame(['status' => 'done'], Validator::task(['status' => 'done'], partial: true));
    }

    public function testPartialUpdateWithNothingToUpdateIsRejected(): void
    {
        $this->expectException(HttpException::class);
        Validator::task(['unknown' => 1], partial: true);
    }

    public function testListQueryDefaults(): void
    {
        self::assertSame(
            ['page' => 1, 'per_page' => 10, 'status' => null, 'user_id' => null, 'q' => null],
            Validator::taskListQuery([]),
        );
    }

    public function testListQueryRejectsOversizedPage(): void
    {
        $this->expectException(HttpException::class);
        Validator::taskListQuery(['per_page' => '1000']);
    }

    public function testRegistrationLowercasesEmailAndEnforcesPasswordRules(): void
    {
        $out = Validator::registration(['name' => 'A', 'email' => ' Foo@Example.COM ', 'password' => 'abcdefg1']);
        self::assertSame('foo@example.com', $out['email']);

        $this->expectException(HttpException::class);
        Validator::registration(['name' => 'A', 'email' => 'a@b.co', 'password' => 'onlyletters']);
    }
}
