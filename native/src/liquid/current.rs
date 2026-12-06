//! Current acting on an entity's box. The same calculation is used for dropped items
//! and the mob worker's snapshot of the loaded chunks.

use super::{Fluid, Table, View, BUBBLE_COLUMN, EMPTY, FLOODABLE, FLOWING_LAVA, FLOWING_WATER, HORIZONTAL, LAVA, UNKNOWN, WATER, WATERY};

const WATER_PUSH: f64 = 0.014;
const LAVA_PUSH: f64 = 0.0035;
const LAVA_BUOYANCY_HEIGHT: f64 = 0.875;
const INSET: f64 = 0.001;

pub(crate) struct Current {
    pub push: [f64; 3],
    pub lava: bool,
    pub buoyant: bool,
}

fn liquid_at(view: &impl View, table: &Table, x: i32, y: i32, z: i32) -> Option<(Fluid, u8)> {
    let primary = view.block(x, y, z, 0)?;
    let info = table.info.get(&primary).unwrap_or(&UNKNOWN);

    match info.kind {
        WATER | FLOWING_WATER => Some((Fluid::Water, info.level)),
        LAVA | FLOWING_LAVA => Some((Fluid::Lava, info.level)),
        WATERY | BUBBLE_COLUMN => Some((Fluid::Water, 0)),
        _ => {
            let secondary = view.block(x, y, z, 1)?;
            table.water(secondary).map(|water| (Fluid::Water, water.level))
        }
    }
}

fn depth_at(view: &impl View, table: &Table, fluid: Fluid, x: i32, y: i32, z: i32) -> Option<u8> {
    let (found, level) = liquid_at(view, table, x, y, z)?;
    (found == fluid).then_some(level)
}

fn effective_depth(level: u8) -> i32 {
    if level >= 8 { 0 } else { level as i32 }
}

fn normalize([x, y, z]: [f64; 3]) -> [f64; 3] {
    let length = (x * x + y * y + z * z).sqrt();
    if length > 1.0e-9 { [x / length, y / length, z / length] } else { [0.0; 3] }
}

fn direction(view: &impl View, table: &Table, fluid: Fluid, x: i32, y: i32, z: i32, level: u8) -> [f64; 3] {
    let depth = effective_depth(level);
    let mut flow = [0.0; 3];

    for (dx, dz) in HORIZONTAL {
        let (nx, nz) = (x + dx, z + dz);
        let delta = if let Some(side) = depth_at(view, table, fluid, nx, y, nz) {
            effective_depth(side) - depth
        } else {
            let Some(state) = view.block(nx, y, nz, 0) else { continue };

            if !matches!(table.kind(state), EMPTY | FLOODABLE) {
                continue;
            }

            let Some(below) = depth_at(view, table, fluid, nx, y - 1, nz) else { continue };
            effective_depth(below) - depth + 8
        };

        flow[0] += (dx * delta) as f64;
        flow[2] += (dz * delta) as f64;
    }

    if level >= 8 || depth_at(view, table, fluid, x, y - 1, z).is_some_and(|below| below >= 8) {
        flow = normalize(flow);
        flow[1] = -6.0;
    }

    normalize(flow)
}

pub(crate) fn current(view: &impl View, table: &Table, [x, y, z]: [f64; 3], width: f64, height: f64, include_lava: bool) -> Option<Current> {
    let half = width / 2.0;
    let min_x = (x - half + INSET).floor() as i32;
    let max_x = (x + half - INSET).floor() as i32;
    let min_y = (y + INSET).floor() as i32;
    let max_y = (y + height - INSET).floor() as i32;
    let min_z = (z - half + INSET).floor() as i32;
    let max_z = (z + half - INSET).floor() as i32;
    let mut wet = [false; 2];
    let mut flow = [[0.0; 3]; 2];
    let mut lava_buoyant = false;

    for bx in min_x..=max_x {
        for by in min_y..=max_y {
            for bz in min_z..=max_z {
                let Some((fluid, level)) = liquid_at(view, table, bx, by, bz) else { continue };
                let height = y + INSET - by as f64;
                let index = fluid as usize;

                if fluid == Fluid::Water {
                    let surface = if depth_at(view, table, fluid, bx, by + 1, bz).is_some() {
                        1.0
                    } else {
                        (8 - effective_depth(level)) as f64 / 9.0
                    };

                    if height >= surface {
                        continue;
                    }
                } else {
                    if !include_lava || height >= 1.0 {
                        continue;
                    }

                    // Lava still pushes in the top part of the block, above where items float.
                    lava_buoyant |= level < 8 && height < LAVA_BUOYANCY_HEIGHT;
                }

                wet[index] = true;
                let [dx, dy, dz] = direction(view, table, fluid, bx, by, bz, level);
                flow[index][0] += dx;
                flow[index][1] += dy;
                flow[index][2] += dz;
            }
        }
    }

    let water = Fluid::Water as usize;
    let lava = Fluid::Lava as usize;
    if wet[water] {
        Some(Current { push: normalize(flow[water]).map(|component| component * WATER_PUSH), lava: false, buoyant: true })
    } else if wet[lava] {
        Some(Current { push: normalize(flow[lava]).map(|component| component * LAVA_PUSH), lava: true, buoyant: lava_buoyant })
    } else {
        None
    }
}