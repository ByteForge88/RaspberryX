use std::collections::HashMap;

use crate::chunk::{Chunk, MIN_SUBCHUNK};

pub const EDGE: usize = 128;
pub const TEXTURE_SIZE: usize = EDGE * EDGE * 4;

// MapColors.php uses this value for blocks that take their color from the biome.
const BIOME_WATER: u32 = 0x1000000;

pub struct Colors {
    pub blocks: HashMap<u32, u32>,
    pub water: HashMap<u32, u32>,
}

pub fn render(
    chunks: &HashMap<(i32, i32), Chunk>,
    colors: &Colors,
    mut pixels: Vec<u8>,
    left: i32,
    top: i32,
    player_x: i32,
    player_z: i32,
    scale: u32,
    dimension: i32,
) -> Vec<u8> {
    let step = 1 << scale;
    let radius = if dimension == 1 { 64 } else { 128 };
    let min_y = if dimension == 0 { -64 } else { 0 };
    let max_y = [319, 127, 255][dimension as usize];
    let highest: HashMap<_, _> = chunks.iter().map(|(&key, chunk)| {
        let y = chunk.highest_subchunk().map_or(min_y - 1, |sub| ((sub as i32 + MIN_SUBCHUNK) << 4) + 15);
        (key, y.min(max_y))
    }).collect();

    for row in 0..EDGE {
        let z = top + row as i32 * step;
        let dz = i64::from(z) - i64::from(player_z);
        if dz.abs() > i64::from(radius) {
            continue;
        }

        for column in 0..EDGE {
            let x = left + column as i32 * step;
            let dx = i64::from(x) - i64::from(player_x);
            if dx.abs() > i64::from(radius) || dx * dx + dz * dz > i64::from(radius * radius) {
                continue;
            }

            let key = (x >> 4, z >> 4);
            if !chunks.contains_key(&key) {
                continue;
            }

            let pixel = if dimension == 1 {
                nether_pixel(x, z)
            } else if let Some((color, height)) = surface(chunks, &highest, colors, x, z, min_y) {
                let north = surface(chunks, &highest, colors, x, z - step, min_y).map_or(height, |(_, y)| y);
                let shade = if height > north { 255 } else if height < north { 180 } else { 220 };
                shade_color(color, shade)
            } else {
                [0; 4]
            };
            let index = (row * EDGE + column) * 4;
            pixels[index..index + 4].copy_from_slice(&pixel);
        }
    }

    pixels
}

fn surface(
    chunks: &HashMap<(i32, i32), Chunk>,
    highest: &HashMap<(i32, i32), i32>,
    colors: &Colors,
    x: i32,
    z: i32,
    min_y: i32,
) -> Option<(u32, i32)> {
    let key = (x >> 4, z >> 4);
    let chunk = chunks.get(&key)?;
    let (local_x, local_z) = ((x & 15) as usize, (z & 15) as usize);

    for y in (min_y..=highest[&key]).rev() {
        for layer in 0..2 {
            let state = chunk.get_block(local_x, y, local_z, layer);
            if state == chunk.air {
                continue;
            }

            match colors.blocks.get(&state).copied().unwrap_or(0x707070) {
                0 => continue,
                BIOME_WATER => {
                    let biome = chunk.get_biome(local_x, y, local_z);
                    let color = colors.water.get(&biome).copied().unwrap_or(0x4040ff);
                    return Some((color, y));
                }
                color => return Some((color, y)),
            }
        }
    }

    None
}

fn shade_color(color: u32, shade: u32) -> [u8; 4] {
    let component = |shift: u32| (((color >> shift) & 255) * shade / 255) as u8;
    [component(0), component(8), component(16), 255]
}

fn nether_pixel(x: i32, z: i32) -> [u8; 4] {
    let noise = (x as u32).wrapping_mul(73428767) ^ (z as u32).wrapping_mul(912931);
    let shade = if (noise ^ (noise >> 8)) & 3 == 0 { 135 } else { 220 };
    shade_color(0x700200, shade)
}
