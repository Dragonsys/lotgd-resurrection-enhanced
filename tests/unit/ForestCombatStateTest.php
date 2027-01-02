<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Game\ForestCombatState;
use Resurrection\Game\BuffState;
use Resurrection\Game\CompanionState;

final class ForestCombatStateTest extends TestCase
{
    private function state(): array
    {
        return ['enemies'=>[['creatureid'=>'1','creaturelevel'=>10,'creaturehealth'=>1000,
            'creatureattack'=>10,'creaturedefense'=>10,'creaturegold'=>10,'creatureexp'=>10,
            'playerstarthp'=>100,'diddamage'=>0,'creaturename'=>'Opponent','creatureweapon'=>'Claws']],
            'options'=>['type'=>'forest','encounter'=>str_repeat('a',32)]];
    }
    public function testProducerShapesAndRewardLedgers(): void
    {
        $state=$this->state();
        self::assertSame($state,ForestCombatState::read(serialize($state)));
        $state['enemies'][0]['creaturename']='An evil doppleganger of Player';
        unset($state['enemies'][0]['creatureid']); // Historical fallback doppleganger.
        self::assertSame($state,ForestCombatState::read(serialize($state)));
        $state['enemies'][0]['creaturehealth']=200;
        self::assertSame($state,ForestCombatState::read(serialize($state)));
        $state['enemies'][]=$state['enemies'][0]+['istarget'=>true];
        $state['enemies'][0]['creaturehealth']=-1;
        $state['enemies'][0]['dead']=true;
        $state['options']['experience']=[10];
        self::assertSame($state,ForestCombatState::read(serialize($state)));
        $state['enemies'][0]['expgained']=true;
        $state['options']['experiencegained']=[5];
        self::assertSame($state,ForestCombatState::read(serialize($state)));
        $state['enemies'][1]['creatureaiscript']='bundled:gypsy-bandit';
        $state['enemies'][1]['spellpoints']=0;
        self::assertSame($state,ForestCombatState::read(serialize($state)));
    }
    /** The foe's starting hitpoints (Phase 5 task 10): optional, a number from 1; a fight stored without it still reads. */
    public function testRecordedMaximumHitpoints(): void
    {
        $state=$this->state();
        self::assertSame($state,ForestCombatState::read(serialize($state)));
        $state['enemies'][0]['creaturemaxhealth']=1000;
        self::assertSame($state,ForestCombatState::read(serialize($state)));
        $state['enemies'][0]['creaturemaxhealth']='63';
        self::assertSame($state,ForestCombatState::read(serialize($state)));
        foreach ([0,-5,'abc',null,[],2147483648] as $bad) {
            $state['enemies'][0]['creaturemaxhealth']=$bad;
            try { ForestCombatState::read(serialize($state)); self::fail(var_export($bad,true)); }
            catch (\DomainException) { self::addToAssertionCount(1); }
        }
    }
    /** The kind of search that began the fight (Maintenance task 112): one of four values, kept with the fight. */
    public function testTheSearchKindIsOneOfTheFourSearches(): void
    {
        foreach (['','slum','thrill','suicide'] as $search) {
            $state=$this->state();
            $state['options']['search']=$search;
            self::assertSame($state,ForestCombatState::read(serialize($state)),$search);
        }
        // A fight stored before the kind was recorded has none and still reads.
        self::assertArrayNotHasKey('search',ForestCombatState::read(serialize($this->state()))['options']);
        foreach (['normal','Thrill','thrill ','dragon',null,false,0,1,[],['thrill']] as $bad) {
            $state=$this->state();
            $state['options']['search']=$bad;
            try { ForestCombatState::read(serialize($state)); self::fail(var_export($bad,true)); }
            catch (\DomainException) { self::addToAssertionCount(1); }
        }
    }
    /**
     * A fight on the Villages module's road (maintenance task 118) is the Forest's schema under its own type: it reads as
     * 'travel' and never as the Forest's, a Forest fight never reads as a road's, and the Forest's search kind is not a road's.
     */
    public function testTheRoadFightIsTheForestSchemaUnderItsOwnType(): void
    {
        $road=$this->state();
        $road['options']['type']='travel';
        self::assertSame($road,ForestCombatState::read(serialize($road),'travel',['travel']));
        $road['options']['didsurprise']=1;
        $road['options']['maxattacks']=4;
        self::assertSame($road,ForestCombatState::read(serialize($road),'travel',['travel']));
        $road['enemies'][0]['type']='travel';
        self::assertSame($road,ForestCombatState::read(serialize($road),'travel',['travel']));
        $forest=$this->state();
        $forest['enemies'][0]['type']='forest';
        self::assertSame($forest,ForestCombatState::read(serialize($forest)));
        self::assertSame($forest,ForestCombatState::read(serialize($forest),'forest'));
        foreach ([[$road,'forest'],[$forest,'travel']] as [$state,$type]) {
            try { ForestCombatState::read(serialize($state),$type,['travel']); self::fail('A '.$type.' read accepted another type'); }
            catch (\DomainException) { self::addToAssertionCount(1); }
        }
        $road=$this->state();
        $road['options']['type']='travel';
        $road['options']['search']='slum';
        try { ForestCombatState::read(serialize($road),'travel',['travel']); self::fail('A road fight has no search kind'); }
        catch (\DomainException) { self::addToAssertionCount(1); }
        $this->expectException(\InvalidArgumentException::class);
        ForestCombatState::read(serialize($this->state()),'dragon',['travel']);
    }

    /**
     * The game names no road type of its own (maintenance task 175, issue #281): a type other than 'forest' counts only when a
     * module that is on declares it, the game's own types are never a module's, and a declaration that is not a short
     * lower-case word is left out, so any other type throws before the fight is read.
     */
    public function testOnlyATypeAModuleDeclaresReadsAsTheForestSchema(): void
    {
        $road=$this->state();
        $road['options']['type']='zzroad';
        self::assertSame($road,ForestCombatState::read(serialize($road),'zzroad',['zzroad']));
        self::assertSame($road,ForestCombatState::read(serialize($road),'zzroad',['other','zzroad','zzroad']));
        foreach ([[],['travel'],['other'],[null,5,['zzroad']],['Zzroad','zz road','zzroad2','']] as $declared) {
            try { ForestCombatState::read(serialize($road),'zzroad',$declared); self::fail('Accepted an undeclared type: '.json_encode($declared)); }
            catch (\InvalidArgumentException) { self::addToAssertionCount(1); }
        }
        // A type the game keeps for its own fights is not one a declaration can add, and none reads as the Forest's.
        foreach (\Resurrection\Game\ModuleDeclaration::CORE_FIGHT_TYPES as $own) {
            if ($own === 'forest') continue;
            $state=$this->state();
            $state['options']['type']=$own;
            try { ForestCombatState::read(serialize($state),$own,[$own,'forest','travel']); self::fail('Read the game\'s own '.$own.' fight as the Forest\'s'); }
            catch (\InvalidArgumentException) { self::addToAssertionCount(1); }
        }
        // A declared type is the schema's only for a fight that says so itself.
        $forest=$this->state();
        foreach ([$forest,array_replace_recursive($forest,['options'=>['type'=>'zzother']])] as $state) {
            try { ForestCombatState::read(serialize($state),'zzroad',['zzroad','zzother']); self::fail('A fight of another type was read as the declared one'); }
            catch (\DomainException) { self::addToAssertionCount(1); }
        }
    }
    public function testInvalidRewardsOptionsAndStructure(): void
    {
        $base=$this->state(); $cases=[[],false,'invalid', ['enemies'=>[],'options'=>['type'=>'forest']]];
        foreach (['creatureid'=>0,'creaturelevel'=>1.5,'creaturehealth'=>false,'creatureexp'=>-1,
            'creaturegold'=>'1e2','creatureattack'=>[],'creaturedefense'=>INF,'dead'=>true,
            'istarget'=>[],'creatureaiscript'=>'arbitrary php','killedplayer'=>true] as $key=>$value) {
            $s=$base;$s['enemies'][0][$key]=$value;$cases[]=$s;
        }
        foreach ([['type'=>'train'],['type'=>'forest','experience'=>[99999]],['type'=>'forest','maxattacks'=>0],
            ['type'=>'forest','encounter'=>'invalid'],['type'=>'forest','unknown'=>1]] as $options) {
            $s=$base;$s['options']=$options;$cases[]=$s;
        }
        foreach ($cases as $s) {
            try { ForestCombatState::read(serialize($s)); self::fail('Accepted invalid authority'); }
            catch (\DomainException) { self::assertTrue(true); }
        }
        foreach (['','broken','O:8:"stdClass":0:{}',str_repeat('x',1048577)] as $encoded) {
            try { ForestCombatState::read($encoded); self::fail('Accepted invalid serialization'); }
            catch (\DomainException) { self::assertTrue(true); }
        }
    }
    public function testBuffConsumerTypesAndExistingProducerOwnership(): void
    {
        $good=['racialbenefit'=>['name'=>'Elven benefit','rounds'=>-1,'atkmod'=>1.1,'schema'=>'module-raceelf']];
        BuffState::collection($good,[]); self::assertTrue(true);
        $companion=['name'=>'Guard','hitpoints'=>10,'maxhitpoints'=>20,'attack'=>2,'defense'=>3,'abilities'=>['fight'=>true]];
        CompanionState::collection(['guard'=>$companion]); self::assertTrue(true);
        foreach (['hitpoints'=>-1,'maxhitpoints'=>0,'attack'=>[],'abilities'=>['fight'=>[]],'unknown'=>true] as $key=>$value) {
            try { CompanionState::collection(['guard'=>array_replace($companion,[$key=>$value])]);self::fail('Accepted malformed companion'); }
            catch (\DomainException) { self::assertTrue(true); }
        }

        foreach ([['rounds'=>1,'atkmod'=>[]],['rounds'=>1,'atkmod'=>'1e2'],['rounds'=>0],
            ['rounds'=>1,'terminal'=>true],['rounds'=>1,'aura'=>[]],['rounds'=>1,'name'=>[]]] as $buff) {
            try { BuffState::collection(['bad'=>$buff],[]);self::fail('Accepted malformed buff'); }
            catch (\DomainException) { self::assertTrue(true); }
        }
    }
}
