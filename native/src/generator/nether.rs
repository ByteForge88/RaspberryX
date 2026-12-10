//! The Nether's enclosed terrain, lava seas and biome surfaces.

use super::blocks::{self, Block};
use super::features::Canvas;
use crate::chunk::Chunk;
use crate::growth::huge_fungus;
use crate::noise::{Perlin, Simplex};
use crate::random::JavaRandom;

const WIDTH: i32 = 16;
const HEIGHT: i32 = 128;
const LAVA_LEVEL: i32 = 31;
const MARGIN: i32 = 8;
const SIDE: i32 = WIDTH + 2 * MARGIN;

const WASTES: u32 = 8;
const SOUL_SAND_VALLEY: u32 = 178;
const CRIMSON_FOREST: u32 = 179;
const WARPED_FOREST: u32 = 180;
const BASALT_DELTAS: u32 = 181;

const STEP_XZ: usize = 4;
const STEP_Y: usize = 8;
const GRID_SIDE: usize = SIDE as usize / STEP_XZ + 1;
const LEVELS: usize = HEIGHT as usize / STEP_Y + 1;
const GRID_SIZE: usize = GRID_SIDE * GRID_SIDE * LEVELS;

struct Terrain {
    x: i32,
    z: i32,
    blocks: Vec<Block>,
    biomes: [u32; (SIDE * SIDE) as usize],
}

impl Terrain {
    fn index(&self, x: i32, z: i32) -> Option<usize> {
        let (x, z) = (x.wrapping_sub(self.x), z.wrapping_sub(self.z));
        ((0..SIDE).contains(&x) && (0..SIDE).contains(&z)).then(|| (x * SIDE + z) as usize)
    }

    fn biome(&self, x: i32, z: i32) -> u32 {
        self.index(x, z).map_or(WASTES, |i| self.biomes[i])
    }
}

impl Canvas for Terrain {
    fn get(&self, x: i32, y: i32, z: i32) -> Block {
        match self.index(x, z) {
            Some(i) if (0..HEIGHT).contains(&y) => self.blocks[i * HEIGHT as usize + y as usize],
            _ => blocks::AIR,
        }
    }

    fn set(&mut self, x: i32, y: i32, z: i32, block: Block) {
        if let Some(i) = self.index(x, z) {
            if (0..HEIGHT).contains(&y) {
                self.blocks[i * HEIGHT as usize + y as usize] = block;
            }
        }
    }

    fn height(&self) -> i32 {
        HEIGHT
    }
}

fn seeded(seed: i64, x: i32, z: i32) -> JavaRandom {
    let mixed = (seed as u64 ^ (x as u64).wrapping_mul(341873128712) ^ (z as u64).wrapping_mul(132897987541)).wrapping_add(0x9e3779b97f4a7c15);
    let mixed = (mixed ^ (mixed >> 30)).wrapping_mul(0xbf58476d1ce4e5b9);
    let mixed = (mixed ^ (mixed >> 27)).wrapping_mul(0x94d049bb133111eb);
    JavaRandom::new((mixed ^ (mixed >> 31)) as i64)
}

fn index(x: usize, y: usize, z: usize) -> usize {
    (x * GRID_SIDE + z) * LEVELS + y
}

fn lerp(a: f64, b: f64, t: f64) -> f64 {
    a + (b - a) * t
}

fn sample(grid: &[f64; GRID_SIZE], x: usize, y: usize, z: usize) -> f64 {
    let (gx, gy, gz) = (x / STEP_XZ, y / STEP_Y, z / STEP_XZ);
    let u = (x % STEP_XZ) as f64 / STEP_XZ as f64;
    let v = (y % STEP_Y) as f64 / STEP_Y as f64;
    let w = (z % STEP_XZ) as f64 / STEP_XZ as f64;
    let column = |dx, dz| lerp(grid[index(gx + dx, gy, gz + dz)], grid[index(gx + dx, gy + 1, gz + dz)], v);
    lerp(lerp(column(0, 0), column(1, 0), u), lerp(column(0, 1), column(1, 1), u), w)
}

fn noise(random: &mut JavaRandom, x: i32, z: i32, horizontal: f64, vertical: f64) -> [f64; GRID_SIZE] {
    let mut field = [0.0; GRID_SIZE];

    for frequency in [1.0, 2.0, 4.0] {
        let xz = frequency / horizontal;
        Perlin::new(random).add_stepped(
            &mut field, x as f64 * xz, 0.0, z as f64 * xz, GRID_SIDE, LEVELS, GRID_SIDE,
            STEP_XZ as f64 * xz, STEP_Y as f64 * frequency / vertical, STEP_XZ as f64 * xz, frequency.powf(1.35),
        );
    }

    field
}

/// Broad chambers, irregular shelves and a solid envelope at both ends of the height range.
fn density(random: &mut JavaRandom, x: i32, z: i32) -> ([f64; GRID_SIZE], [f64; GRID_SIZE]) {
    let broad = noise(random, x, z, 105.0, 58.0);
    let shelves = noise(random, x, z, 48.0, 27.0);
    let tunnels = noise(random, x, z, 57.0, 39.0);
    let bends = noise(random, x, z, 39.0, 55.0);

    let ground = std::array::from_fn(|i| {
        let y = ((i % LEVELS) * STEP_Y) as f64;
        let roof = ((y - 96.0) / 18.0).clamp(0.0, 1.0).powi(2) * 1.20;
        let ledge = (1.0 - (y - 64.0).abs() / 16.0).max(0.0) * 0.12;
        broad[i] * 0.82 + shelves[i] * 0.48 + roof + ledge - 0.035
    });
    (ground, std::array::from_fn(|i| tunnels[i].abs().max(bends[i].abs())))
}

fn biome(heat: &Simplex, moisture: &Simplex, x: i32, z: i32) -> u32 {
    let (x, z) = (x as f64, z as f64);
    let heat = heat.sample(x / 305.0, z / 305.0) * 0.84 + heat.sample(x / 122.0, z / 122.0) * 0.16;
    let moisture = moisture.sample(x / 305.0, z / 305.0) * 0.84 + moisture.sample(x / 122.0, z / 122.0) * 0.16;

    [
        (WASTES, 0.0, 0.0, 0.0),
        (SOUL_SAND_VALLEY, -0.48, 0.02, 0.045),
        (CRIMSON_FOREST, 0.49, 0.04, 0.025),
        (WARPED_FOREST, 0.04, 0.59, 0.065),
        (BASALT_DELTAS, -0.05, -0.55, 0.06),
    ].into_iter().map(|(id, t, h, bias)| (id, (heat - t).powi(2) + (moisture - h).powi(2) + bias))
        .min_by(|a, b| a.1.total_cmp(&b.1)).unwrap().0
}

fn surface(terrain: &mut Terrain, detail: &Simplex, seed: i64, x: i32, z: i32) {
    let biome = terrain.biome(x, z);
    let patch = detail.sample(x as f64 / 23.0, z as f64 / 23.0);
    let mut random = seeded(seed ^ 897317, x, z);

    for y in 5..123 {
        if terrain.get(x, y, z) != blocks::NETHERRACK {
            continue;
        }

        let above = terrain.get(x, y + 1, z);
        let below = terrain.get(x, y - 1, z);

        if below == blocks::AIR && y > LAVA_LEVEL + 4 {
            match biome {
                BASALT_DELTAS if patch > -0.68 => terrain.set(x, y, z, blocks::BASALT),
                SOUL_SAND_VALLEY => terrain.set(x, y, z, if patch > 0.0 { blocks::SOUL_SAND } else { blocks::SOUL_SOIL }),
                _ => (),
            }

            if biome == SOUL_SAND_VALLEY && random.next_int_bounded(150) == 0 {
                let base = (y - 7 - random.next_int_bounded(20)).max(LAVA_LEVEL + 1);

                for cy in (base..y).rev() {
                    if terrain.get(x, cy, z) != blocks::AIR {
                        break;
                    }

                    terrain.set(x, cy, z, blocks::BASALT);
                }
            } else if random.next_int_bounded(195) == 0 {
                terrain.set(x, y - 1, z, blocks::GLOWSTONE);
            }
        }

        if above != blocks::AIR && above != blocks::LAVA {
            continue;
        }

        let dry = above == blocks::AIR;
        let top = match biome {
            CRIMSON_FOREST if dry && y > LAVA_LEVEL && patch > -0.56 => blocks::CRIMSON_NYLIUM,
            WARPED_FOREST if dry && y > LAVA_LEVEL && patch > -0.52 => blocks::WARPED_NYLIUM,
            SOUL_SAND_VALLEY => if patch > 0.0 { blocks::SOUL_SAND } else { blocks::SOUL_SOIL },
            BASALT_DELTAS if (-0.68..-0.55).contains(&patch) && dry => blocks::MAGMA,
            BASALT_DELTAS if patch > -0.68 => if patch > -0.16 { blocks::BASALT } else { blocks::BLACKSTONE },
            WASTES if (27..=36).contains(&y) && patch > 0.24 => blocks::GRAVEL,
            WASTES if (27..=36).contains(&y) && patch < -0.48 => blocks::SOUL_SAND,
            _ => continue,
        };

        terrain.set(x, y, z, top);

        let filler = match top {
            blocks::CRIMSON_NYLIUM | blocks::WARPED_NYLIUM => blocks::NETHERRACK,
            _ => top,
        };
        if filler != blocks::NETHERRACK {
            for cy in (y - 1 - random.next_int_bounded(3)..y).rev() {
                if terrain.get(x, cy, z) != blocks::NETHERRACK {
                    break;
                }

                terrain.set(x, cy, z, filler);
            }
        }

        if dry && top == blocks::BASALT && patch > 0.2 {
            let height = 1 + (patch * 5.0) as i32 + random.next_int_bounded(3);

            for cy in y + 1..(y + height + 1).min(123) {
                if terrain.get(x, cy, z) != blocks::AIR {
                    break;
                }

                terrain.set(x, cy, z, blocks::BASALT);
            }
        }
    }
}

/// Anchors belong to world-space cells, so the same fungus can reach both sides of a chunk.
fn vegetation(terrain: &mut Terrain, seed: i64, x0: i32, z0: i32) {
    for gx in (x0 - 3).div_euclid(8)..=(x0 + WIDTH + 2).div_euclid(8) {
        for gz in (z0 - 3).div_euclid(8)..=(z0 + WIDTH + 2).div_euclid(8) {
            let mut random = seeded(seed ^ 768149, gx, gz);
            let (x, z) = (gx * 8 + 3 + random.next_int_bounded(2), gz * 8 + 3 + random.next_int_bounded(2));

            if x < x0 - 3 || x >= x0 + WIDTH + 3 || z < z0 - 3 || z >= z0 + WIDTH + 3 {
                continue;
            }

            let y = LAVA_LEVEL + 2 + random.next_int_bounded(73);

            for dy in 0..12 {
                let y = y + dy;

                if (y..y + 5).any(|cy| terrain.get(x, cy, z) != blocks::AIR) {
                    continue;
                }

                let grew = match terrain.get(x, y - 1, z) {
                    blocks::CRIMSON_NYLIUM => huge_fungus(terrain, &mut random, x, y, z, true, true),
                    blocks::WARPED_NYLIUM => huge_fungus(terrain, &mut random, x, y, z, false, true),
                    _ => continue,
                };

                if grew {
                    break;
                }
            }
        }
    }

    for x in x0..x0 + WIDTH {
        for z in z0..z0 + WIDTH {
            let mut random = seeded(seed ^ 927713, x, z);

            for y in LAVA_LEVEL + 2..123 {
                if terrain.get(x, y, z) != blocks::AIR {
                    continue;
                }

                let plant = match terrain.get(x, y - 1, z) {
                    blocks::CRIMSON_NYLIUM => [blocks::CRIMSON_FUNGUS, blocks::CRIMSON_ROOTS, blocks::CRIMSON_ROOTS],
                    blocks::WARPED_NYLIUM => [blocks::WARPED_FUNGUS, blocks::WARPED_ROOTS, blocks::NETHER_SPROUTS],
                    _ => continue,
                };

                if random.next_int_bounded(4) == 0 {
                    terrain.set(x, y, z, plant[random.next_int_bounded(3) as usize]);
                }
            }
        }
    }
}

fn ores(terrain: &mut Terrain, seed: i64, chunk_x: i32, chunk_z: i32) {
    const DEPOSITS: [(Block, i32, i32, i32, i32); 7] = [
        (blocks::QUARTZ_ORE, 16, 12, 10, 117),
        (blocks::NETHER_GOLD_ORE, 10, 8, 10, 117),
        (blocks::MAGMA, 9, 9, 23, 36),
        (blocks::BLACKSTONE, 2, 9, 5, 31),
        (blocks::GRAVEL, 2, 9, 5, 31),
        (blocks::ANCIENT_DEBRIS, 2, 3, 8, 23),
        (blocks::ANCIENT_DEBRIS, 3, 2, 8, 119),
    ];

    for cx in chunk_x - 1..=chunk_x + 1 {
        for cz in chunk_z - 1..=chunk_z + 1 {
            let mut random = seeded(seed ^ 673642, cx, cz);

            for (block, count, size, min, max) in DEPOSITS {
                for _ in 0..count {
                    let (mut x, mut z) = (cx * WIDTH + random.next_int_bounded(WIDTH), cz * WIDTH + random.next_int_bounded(WIDTH));
                    let mut y = min + random.next_int_bounded(max - min + 1);

                    for _ in 0..if block == blocks::ANCIENT_DEBRIS { random.next_int_bounded(size + 1) } else { size } {
                        let axis = random.next_int_bounded(6);

                        if terrain.get(x, y, z) == blocks::NETHERRACK && (block != blocks::ANCIENT_DEBRIS ||
                            [(1, 0, 0), (-1, 0, 0), (0, 1, 0), (0, -1, 0), (0, 0, 1), (0, 0, -1)].into_iter()
                                .all(|(dx, dy, dz)| !matches!(terrain.get(x + dx, y + dy, z + dz), blocks::AIR | blocks::LAVA)))
                        {
                            terrain.set(x, y, z, block);
                        }

                        x += (axis == 0) as i32 - (axis == 1) as i32;
                        y += (axis == 2) as i32 - (axis == 3) as i32;
                        z += (axis == 4) as i32 - (axis == 5) as i32;
                    }
                }
            }
        }
    }
}

pub fn generate(seed: i64, chunk_x: i32, chunk_z: i32, states: &[u32]) -> Chunk {
    let (x0, z0) = (chunk_x * WIDTH, chunk_z * WIDTH);
    let mut random = seeded(seed, 0, 0);
    let (heat, moisture, detail) = (Simplex::new(&mut random), Simplex::new(&mut random), Simplex::new(&mut random));
    let mut terrain = Terrain {
        x: x0 - MARGIN,
        z: z0 - MARGIN,
        blocks: vec![blocks::AIR; (SIDE * SIDE * HEIGHT) as usize],
        biomes: [WASTES; (SIDE * SIDE) as usize],
    };
    let (grid, tunnels) = density(&mut random, terrain.x, terrain.z);

    for lx in 0..SIDE {
        for lz in 0..SIDE {
            let (x, z) = (terrain.x + lx, terrain.z + lz);
            terrain.biomes[(lx * SIDE + lz) as usize] = biome(&heat, &moisture, x, z);
            //Bedrock is continuous within each column and the pattern is shared by all seeds.
            let mut random = seeded(57631, x, z);
            let floor = 1 + random.next_int_bounded(4);
            let roof = 127 - random.next_int_bounded(5);

            for y in 0..HEIGHT {
                let depth = ((32.0 - y as f64) / 18.0).clamp(0.0, 1.0).powi(2) * 1.44;
                let density = sample(&grid, lx as usize, y as usize, lz as usize) + depth;
                let tunnel = || sample(&tunnels, lx as usize, y as usize, lz as usize) < 0.095;
                let block = if y <= floor || y >= roof {
                    blocks::BEDROCK
                } else if ((8..=LAVA_LEVEL).contains(&y) && density > 0.25 || (33..121).contains(&y)) && tunnel() {
                    blocks::AIR
                } else if density > 0.0 {
                    blocks::NETHERRACK
                } else if y <= LAVA_LEVEL {
                    blocks::LAVA
                } else {
                    blocks::AIR
                };

                terrain.set(x, y, z, block);
            }

            surface(&mut terrain, &detail, seed, x, z);
        }
    }

    vegetation(&mut terrain, seed, x0, z0);
    ores(&mut terrain, seed, chunk_x, chunk_z);
    let mut chunk = Chunk::new(states[blocks::AIR as usize], WASTES);

    for x in 0..WIDTH {
        for z in 0..WIDTH {
            let biome = terrain.biome(x0 + x, z0 + z);

            for y in 0..HEIGHT {
                let block = terrain.get(x0 + x, y, z0 + z);
                if block != blocks::AIR {
                    chunk.set_block(x as usize, y, z as usize, 0, states[block as usize]);
                }
                if biome != WASTES {
                    chunk.set_biome(x as usize, y, z as usize, biome);
                }
            }
        }
    }

    chunk
}

pub fn spawn(seed: i64, states: &[u32]) -> (i32, i32, i32) {
    let air = states[blocks::AIR as usize];
    let safe = [blocks::NETHERRACK, blocks::BLACKSTONE, blocks::BASALT, blocks::SOUL_SOIL, blocks::CRIMSON_NYLIUM, blocks::WARPED_NYLIUM]
        .map(|block| states[block as usize]);

    for radius in 0i32..=8 {
        for cx in -radius..=radius {
            for cz in -radius..=radius {
                if cx.abs().max(cz.abs()) != radius {
                    continue;
                }

                let chunk = generate(seed, cx, cz, states);

                for y in (LAVA_LEVEL + 4..112).rev() {
                    for x in 0..WIDTH as usize {
                        for z in 0..WIDTH as usize {
                            if safe.contains(&chunk.get_block(x, y - 1, z, 0)) && chunk.get_block(x, y, z, 0) == air &&
                                chunk.get_block(x, y + 1, z, 0) == air
                            {
                                return (cx * WIDTH + x as i32, y, cz * WIDTH + z as i32);
                            }
                        }
                    }
                }
            }
        }
    }

    (0, LAVA_LEVEL + 1, 0)
}
