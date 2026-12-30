<?php

declare(strict_types=1);

namespace LogdWiki;

/**
 * Reads what the wiki pages are built from: the rows of a freshly installed game (so they are what players see, with
 * the installer's later fixes to the masters already applied), and the few facts that live in the game's PHP: the
 * experience table, the Green Dragon's base stats, the version and the Villages module's road monsters.
 *
 * It only reads. Point it at a scratch install (docs/WIKI-GENERATOR.md); a game that staff have edited would put
 * their changes on the wiki.
 *
 * @phpstan-type Creature array{id: int, name: string, level: int, weapon: string, lose: string, win: string, gold: int, exp: int, health: int, attack: int, defense: int, graveyard: bool}
 * @phpstan-type Item array{id: int, name: string, price: int, power: int, tier: int}
 * @phpstan-type Master array{id: int, name: string, level: int, weapon: string, lose: string, win: string, health: int, attack: int, defense: int}
 * @phpstan-type Mount array{id: int, name: string, description: string, category: string, gems: int, gold: int, forestFights: int, buff: array<array-key, mixed>}
 * @phpstan-type Companion array{id: int, name: string, category: string, description: string, attack: int, attackPerLevel: int, defense: int, defensePerLevel: int, health: int, healthPerLevel: int, abilities: array<array-key, mixed>, gold: int, gems: int, location: string, joinText: string, dyingText: string}
 * @phpstan-type Title array{dk: int, male: string, female: string}
 * @phpstan-type Dragon array{name: string, level: int, weapon: string, attack: int, defense: int, health: int}
 * @phpstan-type RoadMonster array{slug: string, level: int, name: string, weapon: string, type: string, lose: string, win: string}
 */
final class Source
{
    public function __construct(
        private readonly \PDO $db,
        private readonly string $root,
        private readonly string $prefix = '',
    ) {
        if (preg_match('/\A[A-Za-z0-9_]*\z/', $prefix) !== 1) {
            throw new \InvalidArgumentException('The table prefix may hold only letters, digits and underscores.');
        }
    }

    /** Opens the database the game's configuration file names (the file scripts/install.php writes). */
    public static function connect(string $configFile, string $root): self
    {
        if (!is_file($configFile) || !is_readable($configFile)) {
            throw new \RuntimeException('The configuration file ' . $configFile . ' cannot be read.');
        }
        $values = (static function (string $file): array {
            require $file;
            return get_defined_vars();
        })($configFile);
        foreach (['DB_HOST', 'DB_USER', 'DB_PASS', 'DB_NAME'] as $key) {
            if (!isset($values[$key]) || !is_string($values[$key])) {
                throw new \RuntimeException('The configuration file does not set $' . $key . '.');
            }
        }
        $host = $values['DB_HOST'];
        $dsn = 'mysql:dbname=' . $values['DB_NAME'] . ';charset=utf8mb4;';
        if (str_contains($host, '/')) {
            $dsn .= 'unix_socket=' . $host;
        } elseif (str_contains($host, ':')) {
            [$name, $port] = explode(':', $host, 2);
            $dsn .= 'host=' . $name . ';port=' . $port;
        } else {
            $dsn .= 'host=' . $host;
        }
        $db = new \PDO($dsn, $values['DB_USER'], $values['DB_PASS'], [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $prefix = isset($values['DB_PREFIX']) && is_string($values['DB_PREFIX']) ? $values['DB_PREFIX'] : '';
        return new self($db, $root, $prefix);
    }

    /** The game version the data was read from (src/Version.php). */
    public function gameVersion(): string
    {
        $text = (string) file_get_contents($this->root . '/src/Version.php');
        if (preg_match("/const string CURRENT = '([^']+)'/", $text, $m) !== 1) {
            throw new \RuntimeException('The version is not in src/Version.php.');
        }
        return $m[1];
    }

    /**
     * Every forest creature, by level, name and id.
     * @return list<Creature>
     */
    public function creatures(): array
    {
        $rows = $this->rows('SELECT * FROM {p}creatures WHERE forest = 1 ORDER BY creaturelevel, creaturename, creatureid');
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => self::int($r, 'creatureid'), 'name' => Wikitext::plain(self::str($r, 'creaturename')),
                'level' => self::int($r, 'creaturelevel'), 'weapon' => Wikitext::plain(self::str($r, 'creatureweapon')),
                'lose' => self::str($r, 'creaturelose'), 'win' => self::str($r, 'creaturewin'),
                'gold' => self::int($r, 'creaturegold'), 'exp' => self::int($r, 'creatureexp'),
                'health' => self::int($r, 'creaturehealth'), 'attack' => self::int($r, 'creatureattack'),
                'defense' => self::int($r, 'creaturedefense'), 'graveyard' => self::int($r, 'graveyard') === 1,
            ];
        }
        return $out;
    }

    /**
     * The weapon shop's stock, by tier and damage.
     * @return list<Item>
     */
    public function weapons(): array
    {
        return $this->items('SELECT * FROM {p}weapons ORDER BY level, damage, weaponid', 'weaponid', 'weaponname', 'damage');
    }

    /**
     * The armor shop's stock, by tier and defense.
     * @return list<Item>
     */
    public function armor(): array
    {
        return $this->items('SELECT * FROM {p}armor ORDER BY level, defense, armorid', 'armorid', 'armorname', 'defense');
    }

    /**
     * The masters, with the installer's REPLACE and UPDATE fixes applied (the database is the installed one).
     * @return list<Master>
     */
    public function masters(): array
    {
        $out = [];
        foreach ($this->rows('SELECT * FROM {p}masters ORDER BY creaturelevel, creatureid') as $r) {
            $out[] = [
                'id' => self::int($r, 'creatureid'), 'name' => Wikitext::plain(self::str($r, 'creaturename')),
                'level' => self::int($r, 'creaturelevel'), 'weapon' => Wikitext::plain(self::str($r, 'creatureweapon')),
                'lose' => self::str($r, 'creaturelose'), 'win' => self::str($r, 'creaturewin'),
                'health' => self::int($r, 'creaturehealth'), 'attack' => self::int($r, 'creatureattack'),
                'defense' => self::int($r, 'creaturedefense'),
            ];
        }
        return $out;
    }

    /**
     * @return list<Mount>
     */
    public function mounts(): array
    {
        $out = [];
        foreach ($this->rows('SELECT * FROM {p}mounts ORDER BY mountid') as $r) {
            $out[] = [
                'id' => self::int($r, 'mountid'), 'name' => Wikitext::plain(self::str($r, 'mountname')),
                'description' => Wikitext::plain(self::str($r, 'mountdesc')), 'category' => Wikitext::plain(self::str($r, 'mountcategory')),
                'gems' => self::int($r, 'mountcostgems'), 'gold' => self::int($r, 'mountcostgold'),
                'forestFights' => self::int($r, 'mountforestfights'), 'buff' => self::unpack(self::str($r, 'mountbuff')),
            ];
        }
        return $out;
    }

    /**
     * @return list<Companion>
     */
    public function companions(): array
    {
        $out = [];
        foreach ($this->rows('SELECT * FROM {p}companions ORDER BY companionid') as $r) {
            $out[] = [
                'id' => self::int($r, 'companionid'), 'name' => Wikitext::plain(self::str($r, 'name')),
                'category' => Wikitext::plain(self::str($r, 'category')), 'description' => Wikitext::plain(self::str($r, 'description')),
                'attack' => self::int($r, 'attack'), 'attackPerLevel' => self::int($r, 'attackperlevel'),
                'defense' => self::int($r, 'defense'), 'defensePerLevel' => self::int($r, 'defenseperlevel'),
                'health' => self::int($r, 'maxhitpoints'), 'healthPerLevel' => self::int($r, 'maxhitpointsperlevel'),
                'abilities' => self::unpack(self::str($r, 'abilities')),
                'gold' => self::int($r, 'companioncostgold'), 'gems' => self::int($r, 'companioncostgems'),
                'location' => Wikitext::plain(self::str($r, 'companionlocation')),
                'joinText' => self::str($r, 'jointext'), 'dyingText' => self::str($r, 'dyingtext'),
            ];
        }
        return $out;
    }

    /**
     * @return list<Title>
     */
    public function titles(): array
    {
        $out = [];
        foreach ($this->rows('SELECT * FROM {p}titles ORDER BY dk, titleid') as $r) {
            $out[] = ['dk' => self::int($r, 'dk'), 'male' => Wikitext::plain(self::str($r, 'male')), 'female' => Wikitext::plain(self::str($r, 'female'))];
        }
        return $out;
    }

    /**
     * The experience needed to advance from each level 1 to 15, for each dragon-kill count asked for, from the game's
     * own function (lib/experience.php).
     *
     * @param list<int> $kills
     * @return array<int, array<int, int>> level => dragon kills => experience
     */
    public function experience(array $kills): array
    {
        require_once $this->root . '/lib/experience.php';
        $table = [];
        for ($level = 1; $level <= 15; $level++) {
            foreach ($kills as $dk) {
                $table[$level][$dk] = (int) \exp_for_next_level($level, $dk);
            }
        }
        return $table;
    }

    /**
     * The Green Dragon's starting stats, read from the code that builds it (lib/dragon_outcomes.php). It is toughened
     * for each dragon the player has already killed.
     *
     * @return Dragon
     */
    public function dragon(): array
    {
        $code = (string) file_get_contents($this->root . '/lib/dragon_outcomes.php');
        $number = static function (string $key) use ($code): int {
            if (preg_match('/"' . $key . '"=>(\d+)/', $code, $m) !== 1) {
                throw new \RuntimeException('The Green Dragon\'s ' . $key . ' is not in lib/dragon_outcomes.php.');
            }
            return (int) $m[1];
        };
        if (preg_match('/"creatureweapon"=>translate_inline\("([^"]+)"\)/', $code, $m) !== 1) {
            throw new \RuntimeException('The Green Dragon\'s weapon is not in lib/dragon_outcomes.php.');
        }
        return [
            'name' => 'Green Dragon', 'level' => $number('creaturelevel'), 'weapon' => $m[1],
            'attack' => $number('creatureattack'), 'defense' => $number('creaturedefense'), 'health' => $number('creaturehealth'),
        ];
    }

    /**
     * The road monsters of the Villages module (modules/villages/roster.php), whose portraits go up with the rest.
     *
     * @return list<RoadMonster>
     */
    public function roadMonsters(): array
    {
        $roster = (static fn (string $file): mixed => require $file)($this->root . '/modules/villages/roster.php');
        if (!is_array($roster)) {
            throw new \RuntimeException('modules/villages/roster.php did not return a list.');
        }
        $out = [];
        foreach ($roster as $entry) {
            if (!is_array($entry) || count($entry) < 7) {
                throw new \RuntimeException('A road monster in modules/villages/roster.php has an unexpected shape.');
            }
            $out[] = [
                'slug' => (string) $entry[0], 'level' => (int) $entry[1], 'name' => Wikitext::plain((string) $entry[2]),
                'weapon' => Wikitext::plain((string) $entry[3]), 'type' => (string) $entry[4],
                'lose' => (string) $entry[5], 'win' => (string) $entry[6],
            ];
        }
        return $out;
    }

    /**
     * @return list<Item>
     */
    private function items(string $sql, string $idColumn, string $nameColumn, string $powerColumn): array
    {
        $out = [];
        foreach ($this->rows($sql) as $r) {
            $out[] = [
                'id' => self::int($r, $idColumn), 'name' => Wikitext::plain(self::str($r, $nameColumn)),
                'price' => self::int($r, 'value'), 'power' => self::int($r, $powerColumn), 'tier' => self::int($r, 'level'),
            ];
        }
        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql): array
    {
        $statement = $this->db->query(str_replace('{p}', $this->prefix, $sql));
        if ($statement === false) {
            throw new \RuntimeException('A query failed.');
        }
        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();
        return $rows;
    }

    /** @param array<string, mixed> $row */
    private static function int(array $row, string $key): int
    {
        $value = $row[$key] ?? 0;
        return is_numeric($value) ? (int) $value : 0;
    }

    /** @param array<string, mixed> $row */
    private static function str(array $row, string $key): string
    {
        $value = $row[$key] ?? '';
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * A serialized PHP array stored in a column (a mount's buff, a companion's abilities). Objects are never made.
     *
     * @return array<array-key, mixed>
     */
    private static function unpack(string $stored): array
    {
        if ($stored === '') {
            return [];
        }
        $value = @unserialize($stored, ['allowed_classes' => false]);
        return is_array($value) ? $value : [];
    }
}
