#!/usr/bin/env python3
"""Import a Bedrock LevelDB or Java Anvil world into a new RaspberryX world folder."""

import argparse
import gzip
import hashlib
import json
import math
import re
import shutil
import struct
import subprocess
import sys
import tempfile
import time
import zlib
from collections import Counter
from contextlib import closing
from io import BytesIO
from pathlib import Path

try:
    from leveldb import LevelDB, LevelDBException
    from nbtlib import Byte, ByteArray, Compound, Double, File, Float, Int, List, String
except ModuleNotFoundError:
    sys.exit("Install the importer dependencies with python -m pip install amulet-leveldb==1.1.1 nbtlib==2.0.4")

ROOT = Path(__file__).resolve().parent.parent
BLOCK_STATES = ROOT / "resources" / "vanilla" / "block_states.json"
CONVERTED_DIRECTORY = ".raspberryx"
AIR = "minecraft:air"
DIMENSIONS = {
    0: ("", "void", -4, 19, 1),
    1: ("nether", "nether", 0, 7, 8),
    2: ("the_end", "the_end", 0, 15, 9),
}
DATA_3D, SUBCHUNK, LEGACY_TERRAIN, BLOCK_ENTITIES, LEGACY_ACTORS = 0x2B, 0x2F, 0x30, 0x31, 0x32
PALETTE_BITS = {0, 1, 2, 3, 4, 5, 6, 8, 16}
PLAYER_UUID = re.compile(r"[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}", re.IGNORECASE)
PLAYER_XUID = re.compile(r"[1-9][0-9]{0,19}")
ANVIL_SECTOR_BYTES = 4096
POCKETMINE_ANVIL_BLOCK_IDS = {125: 158, 126: 157, 157: 125, 158: 126}
POCKETMINE_ANVIL_FENCE_IDS = (85, 188, 189, 190, 192, 191)


def read_exact(stream, size):
    data = stream.read(size)
    if len(data) != size:
        raise ValueError("Truncated chunk data")
    return data


def read_level_dat(source):
    data = (source / "level.dat").read_bytes()
    version, length = struct.unpack("<II", data[:8])
    if version not in (8, 9, 10) or length != len(data) - 8:
        raise ValueError("Unsupported or truncated Bedrock level.dat")
    stream = BytesIO(data[8:])
    level = File.parse(stream, byteorder="little")
    if stream.tell() != length:
        raise ValueError("Unexpected data after level.dat NBT")
    return level


def unpack_palette(stream, bits, read_entry):
    if bits not in PALETTE_BITS:
        raise ValueError(f"Invalid palette bit width {bits}")
    if bits == 0:
        return [read_entry(stream)], None

    per_word = 32 // bits
    word_count = (4096 + per_word - 1) // per_word
    words = read_exact(stream, word_count * 4)
    count, = struct.unpack("<I", read_exact(stream, 4))
    if not 1 <= count <= min(4096, 1 << bits):
        raise ValueError(f"Invalid palette size {count}")

    palette = [read_entry(stream) for _ in range(count)]
    mask = (1 << bits) - 1
    indices = [
        (word >> (entry * bits)) & mask
        for word, in struct.iter_unpack("<I", words)
        for entry in range(per_word)
    ][:4096]
    if max(indices) >= count:
        raise ValueError("Palette index points outside its palette")
    return palette, indices


def read_block_state(stream, states):
    tag = File.parse(stream, byteorder="little")
    name = str(tag["name"])
    if name not in states:
        raise ValueError(f"Block {name} is absent from RaspberryX's block registry")
    properties = {key: allowed[0] for key, allowed in states[name].items()}
    values = tag["states"]
    if not values.keys() <= properties.keys():
        raise ValueError(f"Block {name} has incompatible properties {dict(values)}")
    for key, value in values.items():
        allowed = states[name][key]
        if isinstance(value, String):
            decoded = str(value)
        elif isinstance(value, Byte) and type(allowed[0]) is bool and int(value) in (0, 1):
            decoded = bool(value)
        elif isinstance(value, (Byte, Int)):
            decoded = int(value)
        else:
            raise ValueError(f"Unsupported value {value!r} for {name}.{key}")
        if not any(type(decoded) is type(candidate) and decoded == candidate for candidate in allowed):
            raise ValueError(f"Invalid value {decoded!r} for {name}.{key}")
        properties[key] = decoded
    return name, properties


def read_subchunk(raw, y, states):
    stream = BytesIO(raw)
    version, layer_count = read_exact(stream, 2)
    if version == 9:
        stored_y, = struct.unpack("<b", read_exact(stream, 1))
        if stored_y != y:
            raise ValueError(f"Subchunk Y {stored_y} differs from key Y {y}")
    elif version != 8:
        raise ValueError(f"Unsupported Bedrock subchunk version {version}")
    if layer_count > 2:
        raise ValueError(f"Subchunk has {layer_count} layers, RaspberryX supports two")

    layers = []
    for _ in range(layer_count):
        header = read_exact(stream, 1)[0]
        if header & 1:
            raise ValueError("Found a runtime-ID palette in a saved subchunk")
        layers.append(unpack_palette(stream, header >> 1, lambda stream: read_block_state(stream, states)))
    if stream.read(1):
        raise ValueError("Unexpected data after subchunk palettes")
    return layers or [([(AIR, {})], None)]


def read_biome_id(stream):
    biome, = struct.unpack("<I", read_exact(stream, 4))
    if biome > 0xFFFF:
        raise ValueError(f"Invalid biome ID {biome}")
    return biome


def read_biomes(raw, min_y):
    stream = BytesIO(raw)
    read_exact(stream, 512)
    previous = None
    palettes = {}
    for section in range(24):
        header = stream.read(1)
        if not header:
            break
        bits = header[0] >> 1
        if bits != 127:
            previous = unpack_palette(stream, bits, read_biome_id)
        # Some converted worlds omit biomes before the first palette. Use the dimension default.
        if previous is not None:
            palettes[min_y + section] = previous
    if stream.read(1):
        raise ValueError("Unexpected data after 3D biome palettes")
    return palettes


def write_varint(value):
    data = bytearray()
    while value >= 128:
        data.append((value & 127) | 128)
        value >>= 7
    data.append(value)
    return data


def write_string(value):
    data = value.encode("utf-8")
    return write_varint(len(data)) + data


def write_block_state(state):
    name, properties = state
    data = write_string(name)
    data.append(len(properties))
    for key, value in properties.items():
        data += write_string(key)
        if type(value) is bool:
            data += bytes((0, value))
        elif isinstance(value, int):
            data += b"\x01" + struct.pack("<i", value)
        else:
            data += b"\x02" + write_string(value)
    return data


def write_palette(storage, write_entry):
    palette, indices = storage
    data = write_varint(len(palette))
    for entry in palette:
        data += write_entry(entry)
    if len(palette) > 1:
        data += struct.pack("<4096H", *indices)
    return data


def read_block_entities(raw, x, z, min_y, max_y):
    stream = BytesIO(raw)
    count = 0
    while stream.tell() < len(raw):
        tag = File.parse(stream, byteorder="little")
        if not (isinstance(tag["id"], String) and all(isinstance(tag[key], Int) for key in ("x", "y", "z"))
                and tag["x"] >> 4 == x and tag["z"] >> 4 == z and min_y * 16 <= tag["y"] < (max_y + 1) * 16):
            raise ValueError("Block entity has an invalid ID or position")
        count += 1
    if stream.tell() != len(raw):
        raise ValueError("Truncated block entity NBT")
    return write_varint(count) + raw


def read_vector(tag, key, length):
    values = tag.get(key)
    if isinstance(values, List) and len(values) == length and all(
        isinstance(value, (int, float)) and math.isfinite(value) for value in values
    ):
        return list(map(float, values))
    return None


def attributes(tag):
    return {
        str(entry["Name"]): entry.get("Current", entry.get("Base"))
        for entry in tag.get("Attributes", ())
        if isinstance(entry, Compound) and "Name" in entry
    }


def encode_nbt(tag):
    stream = BytesIO()
    File(tag).write(stream, byteorder="little")
    return stream.getvalue()


def read_actor_records(db, chunk_key, legacy):
    try:
        digest = db[b"digp" + chunk_key]
    except KeyError:
        stream = BytesIO(legacy)
        while stream.tell() < len(legacy):
            yield File.parse(stream, byteorder="little")
        return

    if len(digest) % 8 != 0:
        raise ValueError("Invalid Bedrock actor digest length")
    for offset in range(0, len(digest), 8):
        try:
            raw = db[b"actorprefix" + digest[offset:offset + 8]]
        except KeyError:
            continue  # The digest can still refer to a removed actor.
        yield File.parse(BytesIO(raw), byteorder="little")


def convert_mob(actor, x, z, seen, mob_types):
    identifier = str(actor.get("identifier", ""))
    if mob_types is not None and identifier not in mob_types:
        return None
    if not identifier or identifier == "minecraft:player" or "Attributes" not in actor:
        return None

    position = read_vector(actor, "Pos", 3)
    if position is None or (math.floor(position[0]) >> 4, math.floor(position[2]) >> 4) != (x, z):
        return None
    unique_id = actor.get("UniqueID")
    if unique_id is not None and unique_id in seen:
        return None

    stats = attributes(actor)
    health = stats.get("minecraft:health", actor.get("Health"))
    if isinstance(health, (int, float)) and (not math.isfinite(health) or health <= 0):
        return None
    yaw, pitch = read_vector(actor, "Rotation", 2) or (0.0, 0.0)
    age = int(actor.get("Age", 0))
    baby = age < 0 or actor.get("IsBaby", 0) or any(
        value.startswith("+") and value.endswith("_baby") for value in map(str, actor.get("definitions", ()))
    )
    result = Compound({
        "BedrockMob": Byte(1), "identifier": String(identifier),
        "X": Double(position[0]), "Y": Double(position[1]), "Z": Double(position[2]),
        "Yaw": Float(yaw), "Pitch": Float(pitch), "IsBaby": Byte(bool(baby)),
        "Age": Int(min(-1, age) if age else -24000) if baby else Int(max(0, age)),
    })
    if isinstance(health, (int, float)):
        result["Health"] = Float(health)
    for key in ("Air", "Fire", "CustomName", "Color", "Sheared", "Saddled", "powered"):
        if key in actor:
            result[key] = actor[key]
    if identifier == "minecraft:slime" and actor.get("Size") in (0, 1, 3):
        result["Variant"] = Int(int(actor["Size"]) + 1)
    armor = actor.get("Armor", ())
    if armor and isinstance(armor[0], Compound) and armor[0].get("Name"):
        result["HeadItem"] = armor[0]
    if unique_id is not None:
        seen.add(unique_id)
    return result


def convert_player(tag, name):
    result = Compound({"DataVersion": Int(1), "World": String(name)})
    dimension = int(tag.get("DimensionId", 0))
    position = read_vector(tag, "Pos", 3)
    if position is not None and dimension in DIMENSIONS:
        position[1] -= 1.62  # Bedrock saves the player's eye position.
        result["Pos"] = List[Double](position)
        result["DimensionId"] = Int(dimension)
        result["Rotation"] = List[Float](read_vector(tag, "Rotation", 2) or (0.0, 0.0))

    for target, source in (
        ("XpLevel", "PlayerLevel"), ("XpP", "PlayerLevelProgress"), ("SeenCredits", "HasSeenCredits"),
        ("PlayerGameType", "PlayerGameMode"), ("Armor", "Armor"), ("Inventory", "Inventory"),
        ("Offhand", "Offhand"), ("EnderChestInventory", "EnderChestInventory"), ("Air", "Air"),
        ("Fire", "Fire"), ("SelectedInventorySlot", "SelectedInventorySlot"), ("EnchantmentSeed", "EnchantmentSeed"),
        ("FallDistance", "FallDistance"), ("ActiveEffects", "ActiveEffects"),
    ):
        if source in tag:
            result[target] = tag[source]
    stats = attributes(tag)
    for field, attribute, kind in (
        ("Health", "minecraft:health", Float), ("FoodLevel", "minecraft:player.hunger", Int),
        ("FoodSaturationLevel", "minecraft:player.saturation", Float),
        ("FoodExhaustionLevel", "minecraft:player.exhaustion", Float),
    ):
        value = stats.get(attribute, tag.get(field))
        if isinstance(value, (int, float)) and math.isfinite(value):
            result[field] = kind(value)
    spawn_dimension = int(tag.get("SpawnDimension", -1))
    spawn_keys = ("SpawnX", "SpawnY", "SpawnZ")
    if spawn_dimension in DIMENSIONS and all(isinstance(tag.get(key), Int) for key in spawn_keys):
        _, _, low, high, _ = DIMENSIONS[spawn_dimension]
        if low * 16 <= tag["SpawnY"] < (high + 1) * 16:
            result.update({key: tag[key] for key in spawn_keys})
            result["SpawnWorld"] = String(name)
            result["SpawnDimension"] = Int(spawn_dimension)
            result["SpawnBed"] = Byte(spawn_dimension == 0 and all(
                isinstance(tag.get(f"SpawnBlockPosition{axis}"), Int) and tag[f"SpawnBlockPosition{axis}"] != -2147483648
                for axis in "XYZ"
            ))
    return result


def export_players(db, stage, name):
    links = {}
    records = []
    for key in db.keys():
        if key == b"~local_player" or key.startswith(b"player_server_"):
            records.append(key)
        elif key.startswith(b"player_") and PLAYER_UUID.fullmatch(key[7:].decode("ascii", errors="replace")):
            link = File.parse(BytesIO(db[key]), byteorder="little")
            msa = str(link.get("MsaId", "")).lower()
            target = str(link.get("ServerId", "")).encode()
            if not target and link.get("identifier") == "minecraft:player":
                target = key
                records.append(key)
            if PLAYER_UUID.fullmatch(msa) and key[7:].lower() == msa.encode() and (target == key or target.startswith(b"player_server_")):
                links.setdefault(target, set()).add(msa)

    root = stage / "bedrock-players"
    if records:
        (root / "xuid").mkdir(parents=True)

    for key in records:
        player = File.parse(BytesIO(db[key]), byteorder="little")
        result = convert_player(player, name)
        xuid = str(player.get("Xuid", player.get("XUID", "")))
        accounts = links.get(key, set())

        if PLAYER_XUID.fullmatch(xuid):
            result["Xuid"] = String(xuid)
            folder, identity = "xuid", xuid
        elif len(accounts) == 1:
            folder, identity = "msa", next(iter(accounts))
        else:
            folder, identity = "unassigned", key.decode("ascii", errors="replace")

        path = root / folder / (identity + ".dat")
        if re.fullmatch(r"[A-Za-z0-9_~-]{1,128}", identity) is None or path.exists():
            path = root / "unassigned" / (hashlib.sha256(key).hexdigest() + ".dat")
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_bytes(zlib.compress(encode_nbt(result)))
    return len(records)


def chunk_records(db):
    # All records for the same X/Z sort together, including records with a dimension suffix.
    current = None
    records = {}
    for key in db.keys():
        size = len(key)
        if size not in (9, 10, 13, 14):
            continue
        section_key = size in (10, 14)
        tag = key[-2] if section_key else key[-1]
        if (section_key and tag != SUBCHUNK) or (not section_key and tag not in (DATA_3D, LEGACY_TERRAIN, BLOCK_ENTITIES, LEGACY_ACTORS)):
            continue
        dimension = struct.unpack_from("<i", key, 8)[0] if size >= 13 else 0
        if dimension not in DIMENSIONS:
            raise ValueError(f"Unsupported Bedrock dimension {dimension}")

        coords = struct.unpack_from("<ii", key)
        if current != coords:
            if current is not None:
                yield current, records
            current, records = coords, {}

        record = (tag, struct.unpack("<b", key[-1:])[0] if section_key else None)
        records.setdefault(dimension, {})[record] = db[key]
    if current is not None:
        yield current, records


def convert_chunk(x, z, records, dimension, states, spawn_column, mobs):
    _, _, min_y, max_y, default_biome = DIMENSIONS[dimension]
    if (LEGACY_TERRAIN, None) in records:
        raise ValueError("Legacy terrain must be upgraded in Bedrock before importing")
    sections = {}
    for (tag, y), raw in records.items():
        if tag == SUBCHUNK:
            if not min_y <= y <= max_y:
                raise ValueError(f"Subchunk Y {y} is outside the dimension")
            sections[y] = read_subchunk(raw, y, states)

    biome_data = records.get((DATA_3D, None))
    biomes = read_biomes(biome_data, min_y) if biome_data is not None else {}
    body = bytearray(struct.pack("<iiB", x, z, max_y - min_y + 1))
    empty = [([(AIR, {})], None)]
    biome_default = ([default_biome], None)
    spawn_y = None
    for y in range(min_y, max_y + 1):
        layers = sections.get(y, empty)
        body += struct.pack("<bB", y, len(layers))
        for layer in layers:
            body += write_palette(layer, write_block_state)
        body += write_palette(biomes.get(y, biome_default), lambda biome: struct.pack("<H", biome))

        if spawn_column is not None:
            palette, indices = layers[0]
            for local_y in range(15, -1, -1):
                index = (spawn_column[0] << 8) | (spawn_column[1] << 4) | local_y
                if palette[0 if indices is None else indices[index]][0] != AIR:
                    spawn_y = y * 16 + local_y + 1
                    break

    body += read_block_entities(records.get((BLOCK_ENTITIES, None), b""), x, z, min_y, max_y)
    body += write_varint(len(mobs))
    for mob in mobs:
        body += encode_nbt(mob)
    if len(body) > 64 * 1024 * 1024:
        raise ValueError("Chunk exceeds RaspberryX's size limit")
    return b"RXCH\x01" + zlib.compress(body), spawn_y


def import_world(source, destination, name, registry_path, mob_types):
    if not (source / "db" / "CURRENT").is_file():
        raise ValueError("Expected a Bedrock world folder with level.dat and db/CURRENT")
    if re.fullmatch(r"[A-Za-z0-9][A-Za-z0-9 _-]{0,63}", name) is None:
        raise ValueError("Choose a destination name of 1–64 letters, digits, spaces, underscores or hyphens")
    if destination == source or (source in destination.parents and destination != source / CONVERTED_DIRECTORY):
        raise ValueError("Choose a destination outside the source world")
    if destination.exists() or destination.is_symlink():
        raise FileExistsError(f"Destination already exists: {destination}")

    level = read_level_dat(source)
    registry = json.loads(registry_path.read_text(encoding="utf-8"))
    spawn_x, spawn_z = int(level.get("SpawnX", 0)), int(level.get("SpawnZ", 0))
    spawn_y = int(level.get("SpawnY", 32767))
    spawn = None
    fallback = None
    counts = Counter()
    seen = set()
    mob_count = 0
    destination.parent.mkdir(parents=True, exist_ok=True)

    with tempfile.TemporaryDirectory(prefix=".bedrock-import-", dir=destination.parent) as tmp:
        stage = Path(tmp) / "world"
        stage.mkdir()
        snapshot = Path(tmp) / "db"
        shutil.copytree(source / "db", snapshot)

        with closing(LevelDB(str(snapshot))) as db:
            for (x, z), dimensions in chunk_records(db):
                for dimension, records in dimensions.items():
                    folder, _, _, _, _ = DIMENSIONS[dimension]
                    spawn_chunk = dimension == 0 and x == spawn_x >> 4 and z == spawn_z >> 4
                    column = (spawn_x & 15, spawn_z & 15) if spawn_chunk else None
                    if column is None and dimension == 0 and fallback is None:
                        column = (8, 8)
                    try:
                        chunk_key = struct.pack("<iii", x, z, dimension) if dimension else struct.pack("<ii", x, z)
                        mobs = []
                        for actor in read_actor_records(db, chunk_key, records.get((LEGACY_ACTORS, None), b"")):
                            mob = convert_mob(actor, x, z, seen, mob_types)
                            if mob is not None:
                                mobs.append(mob)
                        data, surface = convert_chunk(x, z, records, dimension, registry["blocks"], column, mobs)
                        mob_count += len(mobs)
                    except (ValueError, KeyError, struct.error) as error:
                        raise ValueError(f"Dimension {dimension}, chunk {x}, {z}: {error}") from error

                    if spawn_chunk and (-64 <= spawn_y <= 320 or surface is not None):
                        spawn = [spawn_x + 0.5, spawn_y if -64 <= spawn_y <= 320 else surface, spawn_z + 0.5]
                    if column is not None and surface is not None and fallback is None:
                        fallback = [x * 16 + column[0] + 0.5, surface, z * 16 + column[1] + 0.5]

                    region = stage / folder / "chunks" / f"{x >> 5}.{z >> 5}"
                    region.mkdir(parents=True, exist_ok=True)
                    (region / f"{x}.{z}.chunk").write_bytes(data)
                    counts[dimension] += 1
            player_count = export_players(db, stage, name)

        if counts[0] == 0 or (spawn is None and fallback is None):
            raise ValueError("No spawn position or usable terrain found in the Overworld")
        for dimension in counts:
            folder, generator, _, _, _ = DIMENSIONS[dimension]
            metadata = {
                "formatVersion": 1, "name": name, "generator": generator, "generatorSettings": "",
                "createdAt": int(time.time()), "blockDataVersion": registry["version"],
                "seed": int(level.get("RandomSeed", 0)), "time": max(0, int(level.get("Time", 0))),
            }
            if dimension == 0:
                metadata["spawn"] = spawn if spawn is not None else fallback
            (stage / folder / "world.dat").write_text(json.dumps(metadata, indent=2) + "\n", encoding="utf-8")

        # Publish a complete directory on the same filesystem.
        if destination.exists() or destination.is_symlink():
            raise FileExistsError(f"Destination already exists: {destination}")
        stage.rename(destination)

    for dimension, count in sorted(counts.items()):
        print(f"{DIMENSIONS[dimension][0] or 'overworld'}: {count} chunks")
    print(f"Converted {mob_count} mob records and {player_count} player records")
    print(f"Imported {destination}")


def normalize_pocketmine_chunk(chunk):
    changed = False
    for section in chunk.get("Level", {}).get("Sections", []):
        if "Blocks" not in section:
            continue

        blocks = bytearray(section["Blocks"].tobytes())
        data = bytearray(section["Data"].tobytes())
        extended = section.get("Add")
        if len(blocks) != 4096 or len(data) != 2048 or (extended is not None and len(extended) != 2048):
            raise ValueError("Invalid PocketMine Anvil section arrays")

        section_changed = False
        for index, block in enumerate(blocks):
            if block not in POCKETMINE_ANVIL_BLOCK_IDS and block not in (43, 85, 175):
                continue

            shift = (index & 1) * 4
            offset = index >> 1
            if extended is not None and (int(extended[offset]) >> shift) & 15:
                continue

            meta = (data[offset] >> shift) & 15
            java_block = POCKETMINE_ANVIL_BLOCK_IDS.get(block, block)
            java_meta = meta
            if block in (43, 157):
                java_meta = meta & 7
            elif block == 85 and meta < len(POCKETMINE_ANVIL_FENCE_IDS):
                java_block = POCKETMINE_ANVIL_FENCE_IDS[meta]
                java_meta = 0
            elif block == 175 and (meta & 8):
                # Java reads the plant type from the lower half.
                java_meta = 8

            if (java_block, java_meta) != (block, meta):
                blocks[index] = java_block
                data[offset] = (data[offset] & ~(15 << shift)) | (java_meta << shift)
                section_changed = True

        if section_changed:
            section["Blocks"] = ByteArray(memoryview(blocks).cast("b"))
            section["Data"] = ByteArray(memoryview(data).cast("b"))
            changed = True
    return changed


def normalize_pocketmine_region(path):
    sector_size = ANVIL_SECTOR_BYTES
    raw = path.read_bytes()
    if len(raw) < 2 * sector_size:
        raise ValueError(f"Truncated Anvil region header in {path.name}")

    converted = bytearray(raw[:2 * sector_size])
    changed = False
    decompress = {1: gzip.decompress, 2: zlib.decompress, 3: bytes}
    for index in range(0, sector_size, 4):
        location, = struct.unpack_from(">I", raw, index)
        if location == 0:
            continue

        offset = (location >> 8) * sector_size
        capacity = (location & 255) * sector_size
        if offset < 2 * sector_size or capacity < 5 or offset + capacity > len(raw):
            raise ValueError(f"Invalid chunk location in {path.name}")

        size, = struct.unpack_from(">I", raw, offset)
        if not 1 <= size <= capacity - 4:
            raise ValueError(f"Invalid Anvil chunk length in {path.name}")

        codec = raw[offset + 4]
        if codec not in decompress:
            raise ValueError(f"Unsupported PocketMine Anvil compression {codec} in {path.name}")

        record = raw[offset:offset + 4 + size]
        chunk = File.parse(BytesIO(decompress[codec](record[5:])), byteorder="big")
        if normalize_pocketmine_chunk(chunk):
            payload = BytesIO()
            chunk.write(payload, byteorder="big")
            compressed = zlib.compress(payload.getvalue())
            record = struct.pack(">IB", len(compressed) + 1, 2) + compressed
            changed = True

        sectors = (len(record) + sector_size - 1) // sector_size
        if sectors > 255 or len(converted) // sector_size >= 1 << 24:
            raise ValueError(f"Anvil chunk exceeds region limits in {path.name}")
        struct.pack_into(">I", converted, index, (len(converted) // sector_size << 8) | sectors)
        converted.extend(record)
        converted.extend(bytes(sectors * sector_size - len(record)))

    if changed:
        path.write_bytes(converted)


def prepare_anvil_source(source, temp):
    with (source / "level.dat").open("rb") as level:
        if level.peek(2)[:2] != b"\x1f\x8b":
            return source
        with gzip.GzipFile(fileobj=level) as compressed:
            metadata = File.parse(compressed, byteorder="big")

    if "PMWC_Converted" not in metadata.get("Data", {}):
        return source

    print("Detected PocketMine Anvil block IDs. Translating legacy slabs, rails, fences, and plants for Chunker.")
    staged = Path(temp) / "anvil"
    shutil.copytree(source, staged, ignore=shutil.ignore_patterns(CONVERTED_DIRECTORY + "*"))
    for region in staged.rglob("region/r.*.*.mca"):
        normalize_pocketmine_region(region)
    return staged


def convert_anvil(source, destination, chunker):
    java = shutil.which("java")
    if java is None:
        raise ValueError("Java was not found on PATH. Install Java 17 or newer to run Chunker.")

    print("Converting Java Anvil to Bedrock LevelDB with Chunker.")
    result = subprocess.run([
        java, "-jar", str(chunker), "-i", str(source), "-f", "BEDROCK_1_26_70", "-o", str(destination)
    ], check=False)
    if result.returncode != 0:
        raise ValueError(f"Chunker exited with status {result.returncode}")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path, help="world folder, with its server or game stopped")
    parser.add_argument("destination", nargs="?", type=Path, help="new folder inside RaspberryX's worlds directory")
    parser.add_argument("--startup", action="store_true", help="convert the configured world into its .raspberryx folder")
    parser.add_argument("--registry", type=Path, default=BLOCK_STATES, help="RaspberryX block state registry")
    parser.add_argument("--mob-types", help="comma-separated registered RaspberryX mob identifiers")
    parser.add_argument("--chunker", type=Path, help="Chunker CLI JAR for Java Anvil input")
    args = parser.parse_args()
    if args.startup and args.destination is not None:
        parser.error("--startup takes only the source world folder")
    if not args.startup and args.destination is None:
        parser.error("a destination is required for a manual import")

    source = args.source.resolve()
    destination = source / CONVERTED_DIRECTORY if args.startup else args.destination.parent.resolve() / args.destination.name
    name = args.source.name if args.startup else destination.name
    try:
        mob_types = set(args.mob_types.split(",")) if args.mob_types is not None else None
        if args.chunker is None:
            import_world(source, destination, name, args.registry, mob_types)
        else:
            with tempfile.TemporaryDirectory(prefix="raspberryx-anvil-") as temp:
                bedrock = Path(temp) / "bedrock"
                anvil = prepare_anvil_source(source, temp)
                convert_anvil(anvil, bedrock, args.chunker.resolve())
                import_world(bedrock, destination, name, args.registry, mob_types)
    except (OSError, ValueError, KeyError, struct.error, zlib.error, LevelDBException) as error:
        parser.exit(1, f"error: {error}\n")


if __name__ == "__main__":
    main()
