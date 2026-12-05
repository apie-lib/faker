<?php
namespace Apie\Faker\FileFakers;

use Apie\Faker\Interfaces\ApieFileFaker;
use Faker\Generator;
use Nyholm\Psr7\Stream;

/**
 * Generates a 3D Studio (.3ds) file with a random scene of spheres, blocks, cylinders, cones, tori and teapots.
 *
 * @phpstan-type Mesh array{list<array{float, float, float}>, list<array{int, int, int}>}
 */
final class ThreeDsFileFaker implements ApieFileFaker
{
    private const SHAPES = ['box', 'sphere', 'cylinder', 'cone', 'torus', 'teapot', 'teapot'];

    public function createOriginalFilename(Generator $faker): string
    {
        return $faker->word() . '.3ds';
    }

    public function createMimeType(): string
    {
        return 'application/x-3ds';
    }

    public static function isSupported(): bool
    {
        return true;
    }

    /** @return resource */
    public function createResource(Generator $faker, string $originalFilename, string $mimeType): mixed
    {
        $objects = '';
        $count = $faker->numberBetween(2, 6);
        for ($i = 1; $i <= $count; $i++) {
            $shape = $faker->randomElement(self::SHAPES);
            $mesh = match ($shape) {
                'box' => $this->box(),
                'sphere' => $this->sphere(),
                'cylinder' => $this->revolve([[0, -1], [1, -1], [1, 1], [0, 1]], 24),
                'cone' => $this->revolve([[0, -1], [1, -1], [0, 1]], 24),
                'torus' => $this->torus(0.35),
                default => $this->teapot(),
            };
            $scale = $faker->randomFloat(2, 0.6, 2.5);
            $mesh = $this->scale($mesh, [
                $scale * $faker->randomFloat(2, 0.7, 1.4),
                $scale * $faker->randomFloat(2, 0.7, 1.4),
                $scale * $faker->randomFloat(2, 0.7, 1.4),
            ]);
            $mesh = $this->rotate($mesh, 1, $faker->randomFloat(3, 0, 2 * M_PI));
            if ($shape !== 'teapot') {
                $mesh = $this->rotate($mesh, 0, $faker->randomFloat(3, 0, M_PI));
            }
            $mesh = $this->translate($mesh, [
                $faker->randomFloat(2, -12, 12),
                $faker->randomFloat(2, -4, 4),
                $faker->randomFloat(2, -12, 12),
            ]);
            $objects .= $this->objectChunk($shape . $i, $mesh);
        }

        $edit = $this->chunk(0x3D3D, $this->chunk(0x3D3E, pack('V', 3)) . $objects);
        $main = $this->chunk(0x4D4D, $this->chunk(0x0002, pack('V', 3)) . $edit . $this->chunk(0xB000, ''));

        return Stream::create($main)->detach();
    }

    /** @return Mesh */
    private function box(): array
    {
        $vertices = [
            [-1.0, -1.0, -1.0], [1.0, -1.0, -1.0], [1.0, 1.0, -1.0], [-1.0, 1.0, -1.0],
            [-1.0, -1.0, 1.0], [1.0, -1.0, 1.0], [1.0, 1.0, 1.0], [-1.0, 1.0, 1.0],
        ];
        $faces = [
            [0, 1, 2], [0, 2, 3], [4, 6, 5], [4, 7, 6],
            [0, 4, 5], [0, 5, 1], [1, 5, 6], [1, 6, 2],
            [2, 6, 7], [2, 7, 3], [3, 7, 4], [3, 4, 0],
        ];

        return [$vertices, $faces];
    }

    /** @return Mesh */
    private function sphere(float $radius = 1.0, int $segments = 24, int $rings = 12): array
    {
        $profile = [];
        for ($i = 0; $i <= $rings; $i++) {
            $angle = -M_PI / 2 + M_PI * $i / $rings;
            $profile[] = [$radius * cos($angle), $radius * sin($angle)];
        }

        return $this->revolve($profile, $segments);
    }

    /**
     * Creates a surface of revolution around the y axis. Profile points are [radius, height] ordered bottom to top.
     *
     * @param list<array{float|int, float|int}> $profile
     * @return Mesh
     */
    private function revolve(array $profile, int $segments): array
    {
        $vertices = [];
        $rings = [];
        foreach ($profile as [$radius, $height]) {
            if (abs($radius) < 1e-9) {
                $vertices[] = [0.0, (float) $height, 0.0];
                $rings[] = array_fill(0, $segments, count($vertices) - 1);
                continue;
            }
            $ring = [];
            for ($j = 0; $j < $segments; $j++) {
                $angle = 2 * M_PI * $j / $segments;
                $vertices[] = [$radius * cos($angle), (float) $height, $radius * sin($angle)];
                $ring[] = count($vertices) - 1;
            }
            $rings[] = $ring;
        }
        $faces = [];
        for ($i = 0; $i < count($rings) - 1; $i++) {
            for ($j = 0; $j < $segments; $j++) {
                $k = ($j + 1) % $segments;
                $a = $rings[$i][$j];
                $b = $rings[$i][$k];
                $c = $rings[$i + 1][$k];
                $d = $rings[$i + 1][$j];
                // skip degenerate triangles at the poles.
                if ($a !== $c && $a !== $b && $b !== $c) {
                    $faces[] = [$a, $c, $b];
                }
                if ($a !== $d && $c !== $d && $a !== $c) {
                    $faces[] = [$a, $d, $c];
                }
            }
        }

        return [$vertices, $faces];
    }

    /** @return Mesh */
    private function torus(float $tubeRadius, float $majorRadius = 1.0, int $major = 24, int $minor = 12): array
    {
        $vertices = [];
        for ($i = 0; $i < $major; $i++) {
            $u = 2 * M_PI * $i / $major;
            for ($j = 0; $j < $minor; $j++) {
                $v = 2 * M_PI * $j / $minor;
                $r = $majorRadius + $tubeRadius * cos($v);
                $vertices[] = [$r * cos($u), $tubeRadius * sin($v), $r * sin($u)];
            }
        }
        $faces = [];
        for ($i = 0; $i < $major; $i++) {
            for ($j = 0; $j < $minor; $j++) {
                $a = $i * $minor + $j;
                $b = $i * $minor + ($j + 1) % $minor;
                $c = (($i + 1) % $major) * $minor + ($j + 1) % $minor;
                $d = (($i + 1) % $major) * $minor + $j;
                $faces[] = [$a, $c, $b];
                $faces[] = [$a, $d, $c];
            }
        }

        return [$vertices, $faces];
    }

    /** @return Mesh */
    private function teapot(): array
    {
        $body = $this->revolve([
            [0, 0], [0.9, 0], [1.2, 0.2], [1.45, 0.7], [1.45, 1.2], [1.2, 1.7], [0.9, 1.85], [0.85, 1.9],
            [0.7, 1.95], [0.4, 2.15], [0.12, 2.3], [0, 2.3],
        ], 28);
        $knob = $this->translate($this->sphere(0.18, 12, 6), [0, 2.4, 0]);
        // spout: a tapered tube tilted outwards.
        $spout = $this->revolve([[0, 0], [0.4, 0], [0.18, 1.4], [0.24, 1.5], [0, 1.5]], 14);
        $spout = $this->translate($this->rotate($spout, 2, -M_PI / 2 * 0.65), [1.2, 0.5, 0]);
        // handle: a torus standing upright on the opposite side.
        $handle = $this->torus(0.14, 0.6, 20, 8);
        $handle = $this->translate(
            $this->scale($this->rotate($handle, 0, M_PI / 2), [0.8, 1.0, 1.0]),
            [-1.45, 1.05, 0]
        );

        $vertices = [];
        $faces = [];
        foreach ([$body, $knob, $spout, $handle] as [$partVertices, $partFaces]) {
            $offset = count($vertices);
            array_push($vertices, ...$partVertices);
            foreach ($partFaces as [$a, $b, $c]) {
                $faces[] = [$a + $offset, $b + $offset, $c + $offset];
            }
        }

        // center the teapot on the origin.
        return $this->scale($this->translate([$vertices, $faces], [0, -1.15, 0]), [0.9, 0.9, 0.9]);
    }

    /**
     * @param Mesh $mesh
     * @param array{float|int, float|int, float|int} $factor
     * @return Mesh
     */
    private function scale(array $mesh, array $factor): array
    {
        return [
            array_map(fn (array $v) => [$v[0] * $factor[0], $v[1] * $factor[1], $v[2] * $factor[2]], $mesh[0]),
            $mesh[1],
        ];
    }

    /**
     * @param Mesh $mesh
     * @param array{float|int, float|int, float|int} $offset
     * @return Mesh
     */
    private function translate(array $mesh, array $offset): array
    {
        return [
            array_map(fn (array $v) => [$v[0] + $offset[0], $v[1] + $offset[1], $v[2] + $offset[2]], $mesh[0]),
            $mesh[1],
        ];
    }

    /**
     * @param Mesh $mesh
     * @return Mesh
     */
    private function rotate(array $mesh, int $axis, float $angle): array
    {
        $cos = cos($angle);
        $sin = sin($angle);
        $i = ($axis + 1) % 3;
        $j = ($axis + 2) % 3;
        $vertices = array_map(function (array $v) use ($i, $j, $cos, $sin) {
            $result = $v;
            $result[$i] = $v[$i] * $cos - $v[$j] * $sin;
            $result[$j] = $v[$i] * $sin + $v[$j] * $cos;

            return $result;
        }, $mesh[0]);

        return [$vertices, $mesh[1]];
    }

    /** @param Mesh $mesh */
    private function objectChunk(string $name, array $mesh): string
    {
        [$vertices, $faces] = $mesh;
        $vertexData = pack('v', count($vertices));
        foreach ($vertices as $vertex) {
            $vertexData .= pack('g3', ...$vertex);
        }
        $faceData = pack('v', count($faces));
        foreach ($faces as [$a, $b, $c]) {
            $faceData .= pack('v4', $a, $b, $c, 0x0007);
        }
        $triMesh = $this->chunk(0x4110, $vertexData) . $this->chunk(0x4120, $faceData);

        return $this->chunk(0x4000, $name . "\0" . $this->chunk(0x4100, $triMesh));
    }

    private function chunk(int $id, string $data): string
    {
        return pack('vV', $id, 6 + strlen($data)) . $data;
    }
}
