<?php
namespace App\Services;

use Illuminate\Support\Facades\Cache;

/** Category runs coexist; legacy whole-collection operations remain exclusive. */
final class NewsImportLock
{
    private array $held = [];

    public function __construct(private int $seconds, private ?string $category = null) {}

    public function get(): bool
    {
        $gate = Cache::lock('lichtpunt-import', $this->seconds);
        if (!$gate->get()) return false;
        $this->held[] = $gate;
        foreach ($this->category === null ? NewsCategoryBalance::CATEGORIES : [$this->category] as $category) {
            $lock = Cache::lock('lichtpunt-import:'.$category, $this->seconds);
            if (!$lock->get()) { $this->release(); return false; }
            $this->held[] = $lock;
        }
        if ($this->category !== null) {
            $gate->release();
            array_shift($this->held);
        }
        return true;
    }

    /** Explicit recovery requested by the existing news:import --reset-lock command. */
    public function forceRelease(): void
    {
        foreach ($this->category === null ? NewsCategoryBalance::CATEGORIES : [$this->category] as $category) {
            Cache::lock('lichtpunt-import:'.$category, $this->seconds)->forceRelease();
        }
        Cache::lock('lichtpunt-import', $this->seconds)->forceRelease();
        $this->held = [];
    }

    public function release(): void
    {
        foreach (array_reverse($this->held) as $lock) $lock->release();
        $this->held = [];
    }
}
