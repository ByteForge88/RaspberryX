//! Moving a mob's box through the blocks, the way the game does it: down or up first, then
//! along x, then along z, stopping at whatever is in the way, and stepping up small ledges.

use super::blocks::{self, View};

pub const STEP_HEIGHT: f64 = 0.6;

pub const GRAVITY: f64 = 0.08;
pub const JUMP: f64 = 0.42;

const LADDER_THICKNESS: f64 = 3.0 / 16.0;

type Box3 = [f64; 6];

#[derive(Default)]
struct CollisionBoxes {
    solid: Vec<Box3>,
    floors: Vec<Box3>,
}

fn clip(moving: &Box3, block: &Box3, axis: usize, mut delta: f64) -> f64 {
    let (a, b) = ((axis + 1) % 3, (axis + 2) % 3);

    if moving[a + 3] <= block[a] || moving[a] >= block[a + 3] || moving[b + 3] <= block[b] || moving[b] >= block[b + 3] {
        return delta;
    }

    if delta > 0.0 && moving[axis + 3] <= block[axis] {
        delta = delta.min(block[axis] - moving[axis + 3]);
    } else if delta < 0.0 && moving[axis] >= block[axis + 3] {
        delta = delta.max(block[axis + 3] - moving[axis]);
    }

    delta
}

fn slide(moving: &mut Box3, blocks: &CollisionBoxes, axis: usize, mut delta: f64) -> f64 {
    if delta != 0.0 {
        for block in &blocks.solid {
            delta = clip(moving, block, axis, delta);
        }

        if axis == 1 && delta < 0.0 {
            for floor in &blocks.floors {
                delta = clip(moving, floor, axis, delta);
            }
        }

        moving[axis] += delta;
        moving[axis + 3] += delta;
    }

    delta
}

fn ladder_box(x: i32, y: i32, z: i32, flags: u16) -> Option<Box3> {
    let (x, y, z) = (x as f64, y as f64, z as f64);
    let mut bounds = [x, y, z, x + 1.0, y + 1.0, z + 1.0];

    match (flags & blocks::KIND) >> 5 {
        2 => bounds[2] = bounds[5] - LADDER_THICKNESS,
        3 => bounds[5] = bounds[2] + LADDER_THICKNESS,
        4 => bounds[0] = bounds[3] - LADDER_THICKNESS,
        5 => bounds[3] = bounds[0] + LADDER_THICKNESS,
        _ => return None,
    }

    Some(bounds)
}

fn boxes_around(view: &View, area: &Box3, include_liquids: bool) -> CollisionBoxes {
    let mut boxes = CollisionBoxes::default();

    for x in area[0].floor() as i32..=area[3].floor() as i32 {
        for z in area[2].floor() as i32..=area[5].floor() as i32 {
            for y in area[1].floor() as i32 - 1..=area[4].floor() as i32 {
                let (flags, shape) = view.block_shape(x, y, z);
                let liquid = include_liquids && flags & (blocks::WATER | blocks::LAVA) != 0;
                let height = blocks::height(flags);

                if shape[0][4] != 0 {
                    let origin = [x as f64, y as f64, z as f64];

                    for bounds in shape.iter().take_while(|bounds| bounds[4] != 0) {
                        boxes.solid.push(std::array::from_fn(|axis| origin[axis % 3] + f64::from(bounds[axis]) / blocks::BOX_SCALE));
                    }

                    if liquid {
                        boxes.solid.push([origin[0], origin[1], origin[2], origin[0] + 1.0, origin[1] + 1.0, origin[2] + 1.0]);
                    }
                } else if height > 0.0 || liquid {
                    let height = if liquid { height.max(1.0) } else { height };
                    boxes.solid.push([x as f64, y as f64, z as f64, x as f64 + 1.0, y as f64 + height, z as f64 + 1.0]);
                } else if flags & blocks::CLIMBABLE != 0 {
                    if blocks::is_scaffolding(flags) {
                        let top = y as f64 + 1.0;
                        boxes.floors.push([x as f64, top, z as f64, x as f64 + 1.0, top, z as f64 + 1.0]);
                    } else {
                        boxes.solid.extend(ladder_box(x, y, z, flags));
                    }
                }
            }
        }
    }

    boxes
}

pub struct Moved {
    pub x: f64,
    pub y: f64,
    pub z: f64,
    pub hit_x: bool,
    pub hit_y: bool,
    pub hit_z: bool,
    pub on_ground: bool,
}

pub fn move_box(view: &View, x: f64, y: f64, z: f64, width: f64, height: f64, dx: f64, dy: f64, dz: f64, was_on_ground: bool, can_step: bool) -> Moved {
    let half = width / 2.0;
    let start: Box3 = [x - half, y, z - half, x + half, y + height, z + half];

    let area: Box3 = [
        start[0] + dx.min(0.0),
        start[1] + dy.min(0.0),
        start[2] + dz.min(0.0),
        start[3] + dx.max(0.0),
        start[4] + dy.max(0.0) + if can_step { STEP_HEIGHT } else { 0.0 },
        start[5] + dz.max(0.0),
    ];
    let blocks = boxes_around(view, &area, false);

    let mut moved = start;
    let my = slide(&mut moved, &blocks, 1, dy);
    let mut mx = slide(&mut moved, &blocks, 0, dx);
    let mut mz = slide(&mut moved, &blocks, 2, dz);
    let mut on_ground = dy < 0.0 && my != dy;

    if can_step && (mx != dx || mz != dz) && (was_on_ground || on_ground) {
        let mut stepped = start;
        let up = slide(&mut stepped, &blocks, 1, STEP_HEIGHT);
        let sx = slide(&mut stepped, &blocks, 0, dx);
        let sz = slide(&mut stepped, &blocks, 2, dz);
        let down = slide(&mut stepped, &blocks, 1, -up + dy.min(0.0));

        if sx * sx + sz * sz > mx * mx + mz * mz + 1.0e-9 {
            moved = stepped;
            mx = sx;
            mz = sz;
            on_ground = down != -up + dy.min(0.0) || on_ground;
        }
    }

    Moved {
        x: (moved[0] + moved[3]) / 2.0,
        y: moved[1],
        z: (moved[2] + moved[5]) / 2.0,
        hit_x: mx != dx,
        hit_y: my != dy,
        hit_z: mz != dz,
        on_ground,
    }
}

pub fn is_free(view: &View, x: f64, y: f64, z: f64, width: f64, height: f64) -> bool {
    is_clear(view, [x, y, z], [x, y, z], width, height)
}

pub fn is_clear(view: &View, [x, y, z]: [f64; 3], [tx, ty, tz]: [f64; 3], width: f64, height: f64) -> bool {
    let half = width / 2.0;
    let area = [x.min(tx) - half, y.min(ty), z.min(tz) - half, x.max(tx) + half, y.max(ty) + height, z.max(tz) + half];
    clear_area(view, &area, false)
}

fn clear_area(view: &View, area: &Box3, include_liquids: bool) -> bool {
    boxes_around(view, area, include_liquids).solid.iter().all(|block| {
        area[3] <= block[0] || area[0] >= block[3] || area[4] <= block[1] || area[1] >= block[4] || area[5] <= block[2] || area[2] >= block[5]
    })
}

pub fn flight_clear(view: &View, from: [f64; 3], to: [f64; 3], width: f64, height: f64) -> bool {
    let [dx, dy, dz] = [to[0] - from[0], to[1] - from[1], to[2] - from[2]];
    let steps = dx.abs().max(dy.abs()).max(dz.abs()).ceil().max(1.0) as i32;
    let half = width / 2.0;
    let mut last = from;

    for step in 1..=steps {
        let part = step as f64 / steps as f64;
        let [x, y, z] = last;
        let [nx, ny, nz] = [from[0] + dx * part, from[1] + dy * part, from[2] + dz * part];
        let area = [
            x.min(nx) - half + 1.0e-7, y.min(ny) + 1.0e-7, z.min(nz) - half + 1.0e-7,
            x.max(nx) + half - 1.0e-7, y.max(ny) + height - 1.0e-7, z.max(nz) + half - 1.0e-7,
        ];

        if !clear_area(view, &area, true) {
            return false;
        }

        last = [nx, ny, nz];
    }

    true
}
