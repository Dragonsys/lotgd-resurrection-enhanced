<?php
declare(strict_types=1);
namespace Resurrection\Tests;

/**
 * The scene files a test makes for the more particular scenes (maintenance task 110, issue #95): the art for them is
 * generated and added separately, so a test that needs one makes it here, as a copy of the fallback's art in
 * assets/custom/scenes/, and removes it again. A real file of the same name (the art, once it has been added) is moved
 * aside first and put back by restore(), so the test means the same with or without the art, and no image is ever
 * committed for a test.
 */
final class SceneFiles
{
    private const string ASIDE = '.aside-by-test';
    private const string FOLDER = __DIR__ . '/../../assets/custom/scenes';

    /** @var list<string> */
    private array $made = [];
    /** @var list<string> */
    private array $aside = [];

    /** @param list<string> $names the scenes the test may make; their real files are moved aside by setAside() */
    public function __construct(private readonly array $names) {}

    /** Moves the real files of the scenes aside (and puts back any a crashed run left aside). */
    public function setAside(): void
    {
        foreach ($this->names as $name) {
            foreach (['webp', 'png'] as $type) {
                $file = self::FOLDER . "/$name.$type";
                if (is_file($file . self::ASIDE)) { rename($file . self::ASIDE, $file); }
                if (is_file($file)) { rename($file, $file . self::ASIDE); $this->aside[] = $file; }
            }
        }
    }

    /** Makes a scene's file: a WebP of the fallback's 1200x400 art. */
    public function put(string $name): void
    {
        $file = self::FOLDER . "/$name.webp";
        if (!in_array($name, $this->names, true) || is_file($file) || !copy(self::FOLDER . '/fallback.webp', $file)) {
            throw new \LogicException("Could not make the scene file $name.");
        }
        $this->made[] = $file;
    }

    /** Removes the files made and puts the real ones back; says so, for a test that checks its own clean-up. */
    public function restore(): string
    {
        foreach ($this->made as $file) { if (is_file($file)) { unlink($file); } }
        foreach ($this->aside as $file) { if (is_file($file . self::ASIDE)) { rename($file . self::ASIDE, $file); } }
        $this->made = $this->aside = [];
        return 'scene files restored';
    }
}
