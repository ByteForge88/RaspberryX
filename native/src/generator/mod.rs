//! World generators. Their blocks are numbered in blocks.rs. PHP turns those into state IDs
//! once and hands them over, after that a generator needs nothing from PHP.

pub mod old;
pub mod blocks;
pub mod end;
pub mod features;
pub mod nether;
pub mod pre_normal;