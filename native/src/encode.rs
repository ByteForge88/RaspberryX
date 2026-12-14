//! Turns a chunk into the LevelChunk packet the client wants, framed as a batch and compressed,
//! ready for the transport. This is the heavy part of sending chunks and runs on workers.

use crate::chunk::{Chunk, Storage, SubChunk, SIZE};
use twox_hash::XxHash64;

const SUBCHUNK_VERSION: u8 = 9;

const BIT_SIZES: [u32; 9] = [0, 1, 2, 3, 4, 5, 6, 8, 16];

const BIOME_SAME_AS_PREVIOUS: u8 = 0xff;

const LEVEL_CHUNK_PACKET: u32 = 0x3a;

const DIMENSION_NETHER: i32 = 1;
const DIMENSION_END: i32 = 2;

const COMPRESSION_DEFLATE: u8 = 0x00;
const COMPRESSION_NONE: u8 = 0xff;
const DEFLATE_LEVEL: u8 = 6;

pub struct Writer {
    pub data: Vec<u8>,
}

impl Writer {
    pub fn with_capacity(capacity: usize) -> Self {
        Writer { data: Vec::with_capacity(capacity) }
    }

    pub fn byte(&mut self, value: u8) {
        self.data.push(value);
    }

    pub fn var_uint(&mut self, mut value: u32) {
        while value >= 0x80 {
            self.data.push((value as u8 & 0x7f) | 0x80);
            value >>= 7;
        }

        self.data.push(value as u8);
    }

    pub fn var_int(&mut self, value: i32) {
        self.var_uint(((value << 1) ^ (value >> 31)) as u32);
    }

    pub fn bytes(&mut self, bytes: &[u8]) {
        self.data.extend_from_slice(bytes);
    }
}

fn compact(storage: &Storage) -> (Vec<u32>, Option<Vec<u16>>) {
    let Some(indices) = &storage.indices else {
        return (vec![storage.palette[0]], None);
    };

    let mut remap = vec![u16::MAX; storage.palette.len()];
    let mut palette = Vec::new();
    let mut offsets = Vec::with_capacity(SIZE);

    for offset in indices.iter() {
        let old = *offset as usize;

        if remap[old] == u16::MAX {
            remap[old] = palette.len() as u16;
            palette.push(storage.palette[old]);
        }

        offsets.push(remap[old]);
    }

    if palette.len() == 1 {
        return (palette, None);
    }

    (palette, Some(offsets))
}

fn write_storage(writer: &mut Writer, palette: &[u32], offsets: Option<&[u16]>) {
    let bits = BIT_SIZES.into_iter().find(|bits| palette.len() <= 1usize << bits).expect("a palette has at most 4096 entries");

    writer.byte(((bits << 1) | 1) as u8);

    let Some(offsets) = offsets.filter(|_| bits > 0) else {
        writer.var_int(palette[0] as i32);
        return;
    };

    let per_word = (32 / bits) as usize;
    let words = SIZE.div_ceil(per_word);

    for word in 0..words {
        let mut value = 0u32;

        for slot in 0..per_word {
            if let Some(offset) = offsets.get(word * per_word + slot) {
                value |= (*offset as u32) << (slot as u32 * bits);
            }
        }

        writer.bytes(&value.to_le_bytes());
    }

    writer.var_int(palette.len() as i32);

    for value in palette {
        writer.var_int(*value as i32);
    }
}

pub fn dimension_subchunks(dimension: i32) -> (i32, usize) {
    match dimension {
        DIMENSION_NETHER => (0, 8),
        DIMENSION_END => (0, 16),
        _ => (crate::chunk::MIN_SUBCHUNK, crate::chunk::SUBCHUNKS),
    }
}

fn write_terrain(writer: &mut Writer, chunk: &Chunk, dimension: i32, mut on_blob: impl FnMut(&[u8])) {
    let (first, count) = dimension_subchunks(dimension);
    let start = (first - crate::chunk::MIN_SUBCHUNK) as usize;
    let subchunks = &chunk.subchunks[start..start + count];

    for (index, subchunk) in subchunks.iter().enumerate() {
        let start = writer.data.len();
        write_subchunk(writer, subchunk, index as i32 + first);
        on_blob(&writer.data[start..]);
    }

    let start = writer.data.len();
    write_biomes(writer, subchunks);
    on_blob(&writer.data[start..]);
}

fn write_subchunk(writer: &mut Writer, subchunk: &SubChunk, y: i32) {
    writer.byte(SUBCHUNK_VERSION);
    writer.byte(subchunk.layers.len() as u8);
    writer.byte(y as u8);

    for layer in &subchunk.layers {
        let (palette, offsets) = compact(layer);
        write_storage(writer, &palette, offsets.as_deref());
    }
}

fn write_biomes(writer: &mut Writer, subchunks: &[std::sync::Arc<SubChunk>]) {
    let mut previous: Option<u32> = None;

    for subchunk in subchunks {
        let (palette, offsets) = compact(&subchunk.biomes);
        let uniform = offsets.is_none().then_some(palette[0]);

        if uniform.is_some() && previous == uniform {
            writer.byte(BIOME_SAME_AS_PREVIOUS);
        } else {
            write_storage(writer, &palette, offsets.as_deref());
        }

        previous = uniform;
    }
}

fn subchunk_is_air(subchunk: &SubChunk, air: u32) -> bool {
    subchunk.layers.iter().all(|layer| {
        if layer.is_uniform() {
            layer.palette[0] == air
        } else {
            layer.offsets().all(|index| layer.palette[index as usize] == air)
        }
    })
}

pub fn subchunk_payload(subchunk: &SubChunk, y: i32, air: u32) -> Vec<u8> {
    if subchunk_is_air(subchunk, air) {
        return Vec::new();
    }

    let mut writer = Writer::with_capacity(2048);
    write_subchunk(&mut writer, subchunk, y);
    writer.data
}

pub fn chunk_column_batch(chunk: &Chunk, x: i32, z: i32, dimension: i32, threshold: i32) -> Vec<u8> {
    let (first, count) = dimension_subchunks(dimension);
    let start = (first - crate::chunk::MIN_SUBCHUNK) as usize;
    let sections = &chunk.subchunks[start..start + count];
    let limit = sections.iter().rposition(|section| !subchunk_is_air(section, chunk.air)).map_or(1, |index| index + 1);
    let mut payload = Writer::with_capacity(512);
    write_biomes(&mut payload, sections);
    payload.byte(0); //border blocks
    make_level_chunk_batch(x, z, dimension, &payload.data, threshold, &[], Some(limit as i32))
}

pub fn chunk_payload(chunk: &Chunk, dimension: i32, extra: &[u8]) -> Vec<u8> {
    let mut writer = Writer::with_capacity(16 * 1024 + extra.len());
    write_terrain(&mut writer, chunk, dimension, |_| {});
    writer.byte(0); //border blocks
    writer.bytes(extra);
    writer.data
}

pub fn cached_chunk_batch(chunk: &Chunk, chunk_x: i32, chunk_z: i32, dimension: i32, extra: &[u8], threshold: i32) -> Vec<u8> {
    let mut terrain = Writer::with_capacity(16 * 1024);
    let mut blobs = Writer::with_capacity(16 * 1024);
    let mut hashes = Vec::with_capacity(dimension_subchunks(dimension).1 + 1);

    write_terrain(&mut terrain, chunk, dimension, |blob| {
        let hash = XxHash64::oneshot(0, blob);
        hashes.push(hash);
        blobs.bytes(&hash.to_le_bytes());
        blobs.var_uint(blob.len() as u32);
        blobs.bytes(blob);
    });

    let mut tail = Writer::with_capacity(1 + extra.len());
    tail.byte(0); //border blocks
    tail.bytes(extra);
    let batch = level_chunk_batch(chunk_x, chunk_z, dimension, &tail.data, threshold, &hashes);

    // Worker result: the transport batch, followed by the blobs the session can serve.
    let mut result = Writer::with_capacity(batch.len() + blobs.data.len() + 10);
    result.var_uint(batch.len() as u32);
    result.bytes(&batch);
    result.var_uint(hashes.len() as u32);
    result.bytes(&blobs.data);
    result.data
}

pub fn level_chunk_batch(chunk_x: i32, chunk_z: i32, dimension: i32, payload: &[u8], threshold: i32, hashes: &[u64]) -> Vec<u8> {
    make_level_chunk_batch(chunk_x, chunk_z, dimension, payload, threshold, hashes, None)
}

fn make_level_chunk_batch(chunk_x: i32, chunk_z: i32, dimension: i32, payload: &[u8], threshold: i32, hashes: &[u64], limit: Option<i32>) -> Vec<u8> {
    let mut packet = Writer::with_capacity(payload.len() + 32);
    packet.var_uint(LEVEL_CHUNK_PACKET);
    packet.var_int(chunk_x);
    packet.var_int(chunk_z);
    packet.var_int(dimension);
    if let Some(limit) = limit {
        packet.var_uint(0);
        packet.byte(1);
        packet.var_int(limit);
    } else {
        packet.var_uint(dimension_subchunks(dimension).1 as u32);
        packet.byte(0);
    }
    packet.byte(u8::from(!hashes.is_empty()));
    packet.var_uint(hashes.len() as u32);

    for hash in hashes {
        packet.bytes(&hash.to_le_bytes());
    }

    packet.var_uint(payload.len() as u32);
    packet.bytes(payload);
    packet.byte(0); //keep the client's biomes

    let mut batch = Writer::with_capacity(packet.data.len() + 5);
    batch.var_uint(packet.data.len() as u32);
    batch.bytes(&packet.data);

    if threshold < 0 {
        return batch.data;
    }

    if (batch.data.len() as i64) < threshold as i64 {
        let mut out = Vec::with_capacity(batch.data.len() + 1);
        out.push(COMPRESSION_NONE);
        out.extend_from_slice(&batch.data);
        return out;
    }

    let mut out = vec![COMPRESSION_DEFLATE];
    out.extend_from_slice(&miniz_oxide::deflate::compress_to_vec(&batch.data, DEFLATE_LEVEL));
    out
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn var_ints() {
        let mut writer = Writer::with_capacity(16);
        writer.var_int(-1);
        writer.var_int(300);
        writer.var_uint(0x3a);
        assert_eq!(writer.data, vec![0x01, 0xd8, 0x04, 0x3a]);
    }

    #[test]
    fn compressed_batch_inflates_back() {
        let chunk = Chunk::new(1, 1);
        let payload = chunk_payload(&chunk, 0, b"");
        let batch = level_chunk_batch(-3, 7, 0, &payload, 1, &[]);
        assert_eq!(batch[0], COMPRESSION_DEFLATE);
        let raw = miniz_oxide::inflate::decompress_to_vec(&batch[1..]).unwrap();
        assert_eq!(raw, level_chunk_batch(-3, 7, 0, &payload, -1, &[]));
    }

    #[test]
    fn unused_palette_entries_are_not_sent() {
        let mut chunk = Chunk::new(1, 1);
        chunk.set_block(0, -64, 0, 0, 5);
        chunk.set_block(0, -64, 0, 0, 1);
        let mut collected = chunk.clone();
        collected.collect_garbage();
        assert_eq!(chunk_payload(&chunk, 0, b""), chunk_payload(&collected, 0, b""));
    }
}