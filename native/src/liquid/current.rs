//! Current acting on an entity's box. The same calculation is used for dropped items
//! and the mob worker's snapshot of the loaded chunks.

use super::{Table, View, BUBBLE_COLUMN, EMPTY, FLOODABLE, FLOWING_WATER, HORIZONTAL, UNKNOWN, WATER, WATERY};

const PUSH: f64 = 0.014;
const INSET: f64 = 0.001;

fn water_depth(view: &impl View, table: &Table, x: i32, y: i32, z: i32) -> Option<u8> {
    let primary = view.block(x, y, z, 0)?;
    let info = table.info.get(&primary).unwrap_or(&UNKNOWN);

    match info.kind {
        WATER | FLOWING_WATER => Some(info.level),
        WATERY | BUBBLE_COLUMN => Some(0),
        _ => {
            let secondary = view.block(x, y, z, 1)?;
            let water = table.info.get(&secondary)?;
            matches!(water.kind, WATER | FLOWING_WATER).then_some(water.level)
        }
    }
}

fn effective_depth(level: u8) -> i32 {
    if level >= 8 { 0 } else { level as i32 }
}

fn normalize([x, y, z]: [f64; 3]) -> [f64; 3] {
    let length = (x * x + y * y + z * z).sqrt();
    if length > 1.0e-9 { [x / length, y / length, z / length] } else { [0.0; 3] }
}

fn direction(view: &impl View, table: &Table, x: i32, y: i32, z: i32, level: u8) -> [f64; 3] {
    let depth = effective_depth(level);
    let mut flow = [0.0; 3];

    for (dx, dz) in HORIZONTAL {
        let (nx, nz) = (x + dx, z + dz);
        let delta = if let Some(side) = water_depth(view, table, nx, y, nz) {
            effective_depth(side) - depth
        } else {
            let Some(state) = view.block(nx, y, nz, 0) else { continue };

            if !matches!(table.kind(state), EMPTY | FLOODABLE) {
                continue;
            }

            let Some(below) = water_depth(view, table, nx, y - 1, nz) else { continue };
            effective_depth(below) - depth + 8
        };

        flow[0] += (dx * delta) as f64;
        flow[2] += (dz * delta) as f64;
    }

    if level >= 8 || water_depth(view, table, x, y - 1, z).is_some_and(|below| below >= 8) {
        flow = normalize(flow);
        flow[1] = -6.0;
    }

    normalize(flow)
}

pub fn water_current(view: &impl View, table: &Table, [x, y, z]: [f64; 3], width: f64, height: f64) -> Option<[f64; 3]> {
    let half = width / 2.0;
    let min_x = (x - half + INSET).floor() as i32;
    let max_x = (x + half - INSET).floor() as i32;
    let min_y = (y + INSET).floor() as i32;
    let max_y = (y + height - INSET).floor() as i32;
    let min_z = (z - half + INSET).floor() as i32;
    let max_z = (z + half - INSET).floor() as i32;
    let mut wet = false;
    let mut flow = [0.0; 3];

    for bx in min_x..=max_x {
        for by in min_y..=max_y {
            for bz in min_z..=max_z {
                let Some(level) = water_depth(view, table, bx, by, bz) else { continue };
                let surface = if water_depth(view, table, bx, by + 1, bz).is_some() {
                    1.0
                } else {
                    (8 - effective_depth(level)) as f64 / 9.0
                };

                if y + INSET >= by as f64 + surface {
                    continue;
                }

                wet = true;
                let direction = direction(view, table, bx, by, bz, level);
                flow[0] += direction[0];
                flow[1] += direction[1];
                flow[2] += direction[2];
            }
        }
    }

    wet.then(|| normalize(flow).map(|component| component * PUSH))
}