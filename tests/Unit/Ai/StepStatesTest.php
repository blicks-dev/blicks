<?php
declare(strict_types=1);

namespace Blicks\Tests\Unit\Ai;

use Blicks\Ai\Spec\BlockSpec;
use Blicks\Ai\Spec\StepStates;
use PHPUnit\Framework\TestCase;

/** Steps' states follow the Steps block's `current` and `status`, as `useStepStates()` keeps them. */
final class StepStatesTest extends TestCase
{
    /** @param array<string, mixed> $steps */
    private function states(array $steps, int $count = 4): array
    {
        $spec = StepStates::apply(BlockSpec::fromArray([
            'name' => 'blicks/steps',
            'attributes' => $steps,
            'innerBlocks' => array_fill(0, $count, ['name' => 'blicks/step', 'attributes' => ['state' => 'done', 'status' => 'Set by hand']]),
        ]));

        return array_map(static fn (BlockSpec $s): array => [$s->attributes['state'], $s->attributes['status']], $spec->innerBlocks);
    }

    public function test_the_current_step_splits_done_from_upcoming(): void
    {
        $this->assertSame([['done', ''], ['cur', ''], ['next', ''], ['next', '']], $this->states(['current' => 2]));
    }

    public function test_the_status_line_says_where_each_step_is(): void
    {
        $this->assertSame(
            [['done', 'Done'], ['done', 'Done'], ['cur', 'Step 3 of 4'], ['next', 'Upcoming']],
            $this->states(['current' => 3, 'status' => true])
        );
    }

    public function test_no_current_step_means_no_states(): void
    {
        $this->assertSame([['', ''], ['', '']], $this->states([], 2));
    }

    public function test_steps_nested_anywhere_are_kept_in_step(): void
    {
        $spec = StepStates::apply(BlockSpec::fromArray([
            'name' => 'blicks/box',
            'innerBlocks' => [['name' => 'blicks/steps', 'attributes' => ['current' => 1], 'innerBlocks' => [['name' => 'blicks/step'], ['name' => 'blicks/step']]]],
        ]));

        $this->assertSame(['cur', 'next'], array_map(static fn (BlockSpec $s): string => $s->attributes['state'], $spec->innerBlocks[0]->innerBlocks));
    }
}
