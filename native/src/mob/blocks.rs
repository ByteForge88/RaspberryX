//! What mobs need to know about blocks: how high they stand, and whether they are water,
//! lava, something to climb or something that hurts. PHP works this out for a block state
//! the first time a mob comes across it, the table here remembers it.

use std::cell::{Cell, RefCell};
use std::collections::HashMap;
use std::sync::{Arc, RwLock};

use crate::chunk::{Chunk, MAX_Y, MIN_Y};
use crate::light;
use crate::liquid;

pub const HEIGHT: u16 = 0x001f;
pub const KIND: u16 = 0x00e0;
pub const WATER: u16 = 0x0100;
pub const LAVA: u16 = 0x0200;
pub const CLIMBABLE: u16 = 0x0400;
pub const DAMAGE: u16 = 0x0800;
pub const GRASS_BLOCK: u16 = 0x1000;
pub const GRASS_PLANT: u16 = 0x2000;
pub const FIRE: u16 = 0x4000;
pub const BED: u16 = 0x8000;

pub const COBWEB: u16 = 0x0020;
pub const SWEET_BERRY_BUSH: u16 = 0x0040;
pub const POWDER_SNOW: u16 = 0x0060;

pub const SLIME: u16 = 0x0080;
pub const HONEY: u16 = 0x00a0;
pub const SOUL_SAND: u16 = 0x00c0;
pub const HAY: u16 = 0x00e0;
const SCAFFOLDING: u16 = CLIMBABLE | (6 << 5);

const FULL: u16 = 16;

pub const BOX_SCALE: f64 = 32.0;
pub type Shape = [[u8; 6]; 3];

#[derive(Clone)]
pub struct Block {
    flags: u16,
    shape: Shape,
}

const AIR_BLOCK: Block = Block { flags: 0, shape: [[0; 6]; 3] };
const FULL_BLOCK: Block = Block { flags: FULL, ..AIR_BLOCK };
const WATER_BLOCK: Block = Block { flags: WATER, ..AIR_BLOCK };
const LAVA_BLOCK: Block = Block { flags: LAVA, ..AIR_BLOCK };

static BLOCKS: RwLock<Option<Arc<HashMap<u32, Block>>>> = RwLock::new(None);

pub fn table() -> Arc<HashMap<u32, Block>> {
    let guard = BLOCKS.read().unwrap_or_else(|poisoned| poisoned.into_inner());
    guard.clone().unwrap_or_default()
}

pub fn learn(entries: impl Iterator<Item = (u32, u16, Shape)>) {
    let mut guard = BLOCKS.write().unwrap_or_else(|poisoned| poisoned.into_inner());
    let table = guard.get_or_insert_with(Arc::default);
    Arc::make_mut(table).extend(entries.map(|(state, flags, shape)| (state, Block { flags, shape })));
}

pub struct View {
    chunks: HashMap<(i32, i32), Chunk>,
    blocks: Arc<HashMap<u32, Block>>,
    light: Arc<HashMap<u32, light::Props>>,
    liquids: Arc<liquid::Table>,
    unknown: RefCell<Vec<u32>>,
    last: Cell<Option<(i32, i32, *const Chunk)>>,
}

unsafe impl Send for View {}

impl View {
    pub fn new(chunks: HashMap<(i32, i32), Chunk>, blocks: Arc<HashMap<u32, Block>>) -> Self {
        View { chunks, blocks, light: light::table(), liquids: liquid::table(), unknown: RefCell::new(Vec::new()), last: Cell::new(None) }
    }

    pub fn is_loaded(&self, x: i32, z: i32) -> bool {
        self.chunks.contains_key(&(x >> 4, z >> 4))
    }

    pub fn has_open_sky(&self, x: i32, y: i32, z: i32) -> bool {
        self.chunk(x >> 4, z >> 4).is_some_and(|chunk| light::has_open_sky(chunk, (x & 15) as usize, y, (z & 15) as usize, &self.light))
    }

    fn chunk(&self, chunk_x: i32, chunk_z: i32) -> Option<&Chunk> {
        if let Some((x, z, chunk)) = self.last.get() {
            if x == chunk_x && z == chunk_z {
                return Some(unsafe { &*chunk });
            }
        }

        let chunk = self.chunks.get(&(chunk_x, chunk_z))?;
        self.last.set(Some((chunk_x, chunk_z, chunk as *const Chunk)));
        Some(chunk)
    }

    fn lookup(&self, state: u32) -> &Block {
        match self.blocks.get(&state) {
            Some(block) => block,
            None => {
                match self.liquids.kind(state) {
                    liquid::WATER | liquid::FLOWING_WATER | liquid::WATERY | liquid::BUBBLE_COLUMN => return &WATER_BLOCK,
                    liquid::LAVA | liquid::FLOWING_LAVA => return &LAVA_BLOCK,
                    _ => {}
                }

                let mut unknown = self.unknown.borrow_mut();

                if unknown.len() < 4096 && !unknown.contains(&state) {
                    unknown.push(state);
                }
                &FULL_BLOCK
            }
        }
    }

    pub fn block(&self, x: i32, y: i32, z: i32) -> u16 {
        self.block_shape(x, y, z).0
    }

    pub fn block_shape(&self, x: i32, y: i32, z: i32) -> (u16, &Shape) {
        if !(MIN_Y..=MAX_Y).contains(&y) {
            return (AIR_BLOCK.flags, &AIR_BLOCK.shape);
        }

        let Some(chunk) = self.chunk(x >> 4, z >> 4) else {
            return (FULL_BLOCK.flags, &FULL_BLOCK.shape);
        };

        let (lx, lz) = ((x & 15) as usize, (z & 15) as usize);
        let state = chunk.get_block(lx, y, lz, 0);
        let block = if state == chunk.air { &AIR_BLOCK } else { self.lookup(state) };
        let water = chunk.get_block(lx, y, lz, 1);
        let mut flags = block.flags;

        if water != chunk.air {
            flags |= self.lookup(water).flags & WATER;
        }

        (flags, &block.shape)
    }

    pub fn take_unknown(&self) -> Vec<u32> {
        self.unknown.take()
    }

    pub fn liquid_current(&self, position: [f64; 3], width: f64, height: f64) -> Option<[f64; 3]> {
        liquid::entity_current(self, &self.liquids, position, width, height, true).map(|current| current.push)
    }
}

impl liquid::View for View {
    fn block(&self, x: i32, y: i32, z: i32, layer: usize) -> Option<u32> {
        if !(MIN_Y..=MAX_Y).contains(&y) {
            return None;
        }

        let chunk = self.chunk(x >> 4, z >> 4)?;
        Some(chunk.get_block((x & 15) as usize, y, (z & 15) as usize, layer))
    }
}

#[inline]
pub fn height(flags: u16) -> f64 {
    (flags & HEIGHT) as f64 / 16.0
}

#[inline]
pub fn kind(flags: u16) -> u16 {
    if flags & CLIMBABLE == 0 { flags & KIND } else { 0 }
}

#[inline]
pub fn is_scaffolding(flags: u16) -> bool {
    flags & (CLIMBABLE | KIND) == SCAFFOLDING
}

#[inline]
pub fn is_climbable(flags: u16) -> bool {
    flags & CLIMBABLE != 0 && !is_scaffolding(flags)
}

pub fn stuck(flags: u16) -> Option<[f64; 3]> {
    match kind(flags) {
        COBWEB => Some([0.25, 0.05, 0.25]),
        SWEET_BERRY_BUSH => Some([0.8, 0.75, 0.8]),
        POWDER_SNOW => Some([0.9, 1.5, 0.9]),
        _ => None,
    }
}

pub fn fall_multiplier(flags: u16) -> f64 {
    match kind(flags) {
        SLIME => 0.0,
        HONEY | HAY => 0.2,
        _ if flags & BED != 0 => 0.5,
        _ => 1.0,
    }
}

pub fn can_see(view: &View, from: [f64; 3], to: [f64; 3]) -> bool {
    let delta = [to[0] - from[0], to[1] - from[1], to[2] - from[2]];
    let length = (delta[0] * delta[0] + delta[1] * delta[1] + delta[2] * delta[2]).sqrt();
    let steps = (length / 0.2).ceil() as i32;

    for step in 1..steps {
        let part = step as f64 / steps as f64;
        let (x, y, z) = (from[0] + delta[0] * part, from[1] + delta[1] * part, from[2] + delta[2] * part);
        let flags = view.block(x.floor() as i32, y.floor() as i32, z.floor() as i32);

        if is_solid(flags) && y - y.floor() < height(flags) {
            return false;
        }
    }

    true
}

#[inline]
pub fn is_solid(flags: u16) -> bool {
    flags & HEIGHT != 0
}
