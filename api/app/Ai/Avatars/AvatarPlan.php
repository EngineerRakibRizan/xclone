<?php

namespace App\Ai\Avatars;

use App\Models\User;

/**
 * Decides what picture a profile should have, the way a real timeline
 * looks: most people with a first name show a face, plenty show a pet, a
 * view or a hobby instead, and some never set a picture at all.
 *
 * Every picture is generated. No photograph of a real person is ever used
 * for a profile that is not that person.
 *
 * The choice is worked out from the profile's id, so it is the same every
 * time and two runs never disagree.
 */
final class AvatarPlan
{
    public const FACE = 'face';

    public const SCENE = 'scene';

    public const NONE = 'none';

    /** First names the name generator uses: [gender, heritage or null]. */
    private const NAMES = [
        // Women
        'maya' => ['f', null], 'lena' => ['f', 'European'], 'sofia' => ['f', 'Latin American'], 'amara' => ['f', 'West African'],
        'nadia' => ['f', 'Middle Eastern'], 'priya' => ['f', 'South Asian'], 'elena' => ['f', 'European'], 'chloe' => ['f', null],
        'zara' => ['f', 'South Asian'], 'hana' => ['f', 'East Asian'], 'ines' => ['f', 'Latin American'], 'aisha' => ['f', 'Middle Eastern'],
        'camila' => ['f', 'Latin American'], 'freya' => ['f', 'Northern European'], 'mei' => ['f', 'East Asian'], 'fatima' => ['f', 'Middle Eastern'],
        'leila' => ['f', 'Middle Eastern'], 'sana' => ['f', 'South Asian'], 'ananya' => ['f', 'South Asian'], 'ingrid' => ['f', 'Northern European'],
        'yuki' => ['f', 'East Asian'], 'rosa' => ['f', 'Latin American'], 'noor' => ['f', 'Middle Eastern'], 'greta' => ['f', 'Northern European'],
        'mina' => ['f', 'East Asian'], 'farah' => ['f', 'Middle Eastern'], 'sunita' => ['f', 'South Asian'], 'clara' => ['f', 'European'],
        'naomi' => ['f', null], 'elsa' => ['f', 'Northern European'], 'alma' => ['f', 'Latin American'], 'mira' => ['f', 'South Asian'],
        'rima' => ['f', 'Middle Eastern'], 'salma' => ['f', 'Middle Eastern'], 'nia' => ['f', 'West African'], 'shreya' => ['f', 'South Asian'],
        'vera' => ['f', 'Eastern European'], 'paula' => ['f', 'Latin American'], 'edith' => ['f', 'European'], 'tessa' => ['f', 'European'],
        'nora' => ['f', null], 'sadia' => ['f', 'South Asian'], 'esme' => ['f', 'European'], 'tara' => ['f', null],
        'carmen' => ['f', 'Latin American'], 'riya' => ['f', 'South Asian'], 'anika' => ['f', 'South Asian'], 'layla' => ['f', 'Middle Eastern'],
        'marta' => ['f', 'European'], 'tina' => ['f', null], 'asha' => ['f', 'South Asian'], 'lubna' => ['f', 'South Asian'],
        'dalia' => ['f', 'Middle Eastern'], 'parisa' => ['f', 'Middle Eastern'], 'mona' => ['f', 'Middle Eastern'], 'ruby' => ['f', null],
        // Men
        'jimmy' => ['m', null], 'reggie' => ['m', null], 'omar' => ['m', 'Middle Eastern'], 'tariq' => ['m', 'Middle Eastern'],
        'kenji' => ['m', 'East Asian'], 'diego' => ['m', 'Latin American'], 'felix' => ['m', 'European'], 'marcus' => ['m', null],
        'yusuf' => ['m', 'Middle Eastern'], 'arjun' => ['m', 'South Asian'], 'mateo' => ['m', 'Latin American'], 'kwame' => ['m', 'West African'],
        'viktor' => ['m', 'Eastern European'], 'dmitri' => ['m', 'Eastern European'], 'rohan' => ['m', 'South Asian'], 'hassan' => ['m', 'Middle Eastern'],
        'lucas' => ['m', null], 'jonas' => ['m', 'Northern European'], 'andre' => ['m', null], 'theo' => ['m', 'European'],
        'pablo' => ['m', 'Latin American'], 'karim' => ['m', 'Middle Eastern'], 'emeka' => ['m', 'West African'], 'stefan' => ['m', 'European'],
        'caleb' => ['m', null], 'imran' => ['m', 'South Asian'], 'rafael' => ['m', 'Latin American'], 'tobias' => ['m', 'Northern European'],
        'hugo' => ['m', 'European'], 'idris' => ['m', null], 'bao' => ['m', 'Southeast Asian'], 'samir' => ['m', 'Middle Eastern'],
        'javier' => ['m', 'Latin American'], 'tanvir' => ['m', 'South Asian'], 'kofi' => ['m', 'West African'], 'anton' => ['m', 'Eastern European'],
        'oscar' => ['m', null], 'dev' => ['m', 'South Asian'], 'lars' => ['m', 'Northern European'], 'emil' => ['m', 'Northern European'],
        'rafi' => ['m', 'South Asian'], 'malik' => ['m', null], 'jun' => ['m', 'East Asian'], 'zain' => ['m', 'South Asian'],
        'farid' => ['m', 'Middle Eastern'], 'ravi' => ['m', 'South Asian'], 'ayaan' => ['m', 'South Asian'], 'luca' => ['m', 'European'],
        'milan' => ['m', 'European'], 'bilal' => ['m', 'Middle Eastern'], 'nils' => ['m', 'Northern European'], 'mahir' => ['m', 'South Asian'],
        'joel' => ['m', null], 'sami' => ['m', 'Middle Eastern'], 'otto' => ['m', 'Northern European'], 'kiran' => ['m', 'South Asian'],
        'adnan' => ['m', 'Middle Eastern'], 'silas' => ['m', null], 'bruno' => ['m', 'Latin American'], 'nico' => ['m', 'European'],
        'ezra' => ['m', null], 'wes' => ['m', null], 'gus' => ['m', null], 'ilya' => ['m', 'Eastern European'],
    ];

    /** [age description, share out of 100] */
    private const AGES = [['in their early twenties', 18], ['in their late twenties', 22], ['in their thirties', 30], ['in their forties', 18], ['in their fifties', 9], ['in their sixties', 3]];

    private const PLACES = [
        'outdoors in a park', 'at a café table', 'in the driver\'s seat of a car, selfie angle', 'at home on a sofa', 'at an office desk',
        'on a city street at dusk', 'at the beach, squinting in bright sun', 'on a hiking trail', 'at a wedding, dressed up', 'in a kitchen',
        'in the stands of a football stadium', 'against a plain painted wall', 'on a balcony', 'at a restaurant in the evening',
        'on a train by the window', 'in a garden', 'at a desk lit by a monitor', 'on a rooftop with the city behind', 'in a hallway mirror selfie',
        'at a street market',
    ];

    private const DETAILS = [
        'smiling slightly', 'laughing and looking off camera', 'with a neutral, relaxed expression', 'wearing glasses', 'wearing sunglasses',
        'wearing a cap', 'the focus is a little soft', 'cropped a little too tight', 'in black and white', 'taken from slightly below',
        'a friend\'s shoulder cropped out at the edge', 'holding a coffee cup', 'in a hoodie', 'in a shirt and jacket', 'hair blowing in the wind',
        'lit warmly by evening light',
    ];

    /** Pictures of anything but a face, as plenty of people use. */
    private const SCENES = [
        'a tabby cat asleep on a windowsill', 'a golden retriever in a park', 'a sunset over the sea', 'mountains in morning fog',
        'a cup of coffee on a wooden table', 'a city skyline at night', 'a bicycle leaning on a wall', 'a houseplant by a window',
        'a rainy street seen through a window', 'an old car parked on a quiet street', 'a stack of paperback books', 'a guitar leaning on an amplifier',
        'a bowl of noodles', 'an empty desert road', 'a snow-covered pine forest', 'a lighthouse on a cliff', 'a record player with a vinyl record',
        'a campfire at night', 'a small sailing boat on a lake', 'a black cat staring at the camera',
    ];

    /** interest slug => pictures that hint at the hobby */
    private const HOBBY_SCENES = [
        'football-sports' => ['a floodlit football pitch seen from the stands', 'worn football boots on grass', 'a football on a wet pitch', 'an empty goal at sunset'],
        'technology-ai' => ['a mechanical keyboard with coloured lights', 'a laptop on a messy desk at night', 'a close-up of a circuit board', 'two monitors with code, blurred'],
        'crypto' => ['a laptop on a messy desk at night', 'a close-up of a circuit board', 'a neon sign reflected in a puddle', 'a dark room lit by one screen'],
        'gold-commodities' => ['a notebook and pen beside a laptop', 'office towers seen from street level', 'a desk with a coffee and a blurred chart on a screen'],
        'forex' => ['a notebook and pen beside a laptop', 'an airport departures hall, blurred', 'a desk with a coffee and a blurred chart on a screen'],
        'stocks' => ['office towers seen from street level', 'a folded newspaper and reading glasses', 'a desk with a coffee and a blurred chart on a screen'],
        'business-economics' => ['a small shop front in morning light', 'a notebook and pen beside a laptop', 'a warehouse aisle', 'a busy street market from above'],
        'breaking-news' => ['a folded newspaper next to a coffee', 'an old radio on a shelf', 'a rainy city street at night'],
        'politics-world-news' => ['a folded newspaper next to a coffee', 'a globe on a desk', 'an old map pinned to a wall'],
        'entertainment' => ['red cinema seats in an empty theatre', 'a stage with coloured lights', 'a shelf of film cases', 'headphones on a desk'],
    ];

    /** Drawn pictures, for the accounts that use a cartoon. */
    private const DRAWINGS = [
        'a flat cartoon fox wearing headphones', 'a pixel-art astronaut', 'a simple line drawing of a cat', 'a hand-drawn doodle of a coffee cup with a face',
        'an abstract pattern of overlapping circles in two colours', 'a watercolour of a mountain', 'a retro 8-bit character in sunglasses',
        'a cartoon owl in a scarf', 'a minimalist paper-cut wave', 'a cartoon cactus in a pot',
    ];

    /**
     * @return array{kind: string, prompt: ?string}
     */
    public static function for(User $profile): array
    {
        $seed = fn (string $what) => crc32($what.':'.$profile->id);
        $roll = $seed('kind') % 100;
        $person = self::person($profile);

        // A named person mostly shows a face. A nickname or a caption
        // ("Night Owl", "Pip Hunter") mostly does not.
        $kind = match (true) {
            $person !== null && $roll < 76 => self::FACE,
            $person !== null && $roll < 90 => self::SCENE,
            $person === null && $roll < 84 => self::SCENE,
            default => self::NONE,
        };

        return ['kind' => $kind, 'prompt' => match ($kind) {
            self::FACE => self::facePrompt($person, $seed),
            self::SCENE => self::scenePrompt($profile, $seed),
            default => null,
        }];
    }

    /**
     * Who the display name suggests: [gender, heritage], or null when the
     * name is not a first name the generator knows.
     *
     * @return array{0: string, 1: ?string}|null
     */
    public static function person(User $profile): ?array
    {
        $first = mb_strtolower((string) strtok(trim((string) $profile->name), ' '));

        return self::NAMES[$first] ?? null;
    }

    private static function facePrompt(array $person, callable $seed): string
    {
        [$gender, $heritage] = $person;
        $who = trim(($heritage ? $heritage.' ' : '').($gender === 'f' ? 'woman' : 'man'));

        return sprintf(
            'A casual profile photo of a %s %s, %s, %s. An ordinary person, not a model. Taken on a phone in natural light, like a real snapshot: '
            .'not a studio portrait, not retouched, slightly imperfect framing. Head and shoulders, square picture. No text, no watermark, no logos.',
            $who,
            self::weighted(self::AGES, $seed('age')),
            self::PLACES[$seed('place') % count(self::PLACES)],
            self::DETAILS[$seed('detail') % count(self::DETAILS)],
        );
    }

    private static function scenePrompt(User $profile, callable $seed): string
    {
        // One in six uses a drawing instead of a photo.
        if ($seed('drawn') % 6 === 0) {
            return 'A profile picture: '.self::DRAWINGS[$seed('drawing') % count(self::DRAWINGS)].'. Simple, centred, square. No text, no watermark, no logos.';
        }

        $hobby = self::HOBBY_SCENES[$profile->ai_profile['primary_interest'] ?? ''] ?? [];
        // Half the time the picture hints at what the account talks about.
        $from = $hobby !== [] && $seed('hobby') % 2 === 0 ? $hobby : self::SCENES;

        return 'A casual phone photo of '.$from[$seed('scene') % count($from)].', used as a social media profile picture. '
            .'Natural light, an everyday snapshot, square. No people\'s faces. No text, no watermark, no logos.';
    }

    /** @param  list<array{0: string, 1: int}>  $options */
    private static function weighted(array $options, int $seed): string
    {
        $roll = $seed % array_sum(array_column($options, 1));

        foreach ($options as [$value, $share]) {
            if (($roll -= $share) < 0) {
                return $value;
            }
        }

        return $options[0][0];
    }
}
