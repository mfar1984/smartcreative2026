import * as THREE from 'three';

/*
 | The paints and the materials every car shares.
 */

export const PAINTS = {
    merah: { name: 'Merah Delima', hex: 0xb30d18 },
    biru: { name: 'Biru Kobalt', hex: 0x0b3fb0 },
    emas: { name: 'Emas', hex: 0xe0a826, chrome: true },
    perak: { name: 'Perak', hex: 0xd5dae2, chrome: true },
    hitam: { name: 'Hitam Arang', hex: 0x0c0d10 },
    hijau: { name: 'Hijau Zamrud', hex: 0x0a6a3c },
    jingga: { name: 'Jingga Lava', hex: 0xe2520a },
    ungu: { name: 'Ungu Diraja', hex: 0x4f1c9a },
};

export function paintMaterial(key) {
    const paint = PAINTS[key];

    if (paint.chrome) {
        return new THREE.MeshPhysicalMaterial({ color: paint.hex, metalness: 1, roughness: 0.2, clearcoat: 1, clearcoatRoughness: 0.04 });
    }

    return new THREE.MeshPhysicalMaterial({ color: paint.hex, metalness: 0.88, roughness: 0.3, clearcoat: 1, clearcoatRoughness: 0.025 });
}

export const M = {
    glass: new THREE.MeshPhysicalMaterial({ color: 0x0b1016, metalness: 1, roughness: 0.06, clearcoat: 1, clearcoatRoughness: 0.02 }),
    trim: new THREE.MeshStandardMaterial({ color: 0x0b0c0e, metalness: 0.3, roughness: 0.55 }),
    carbon: new THREE.MeshPhysicalMaterial({ color: 0x101114, metalness: 0.6, roughness: 0.35, clearcoat: 1, clearcoatRoughness: 0.1 }),
    under: new THREE.MeshStandardMaterial({ color: 0x050506, metalness: 0, roughness: 0.95 }),
    underBoth: new THREE.MeshStandardMaterial({ color: 0x050506, metalness: 0, roughness: 0.95, side: THREE.DoubleSide }),
    tyre: new THREE.MeshStandardMaterial({ color: 0x0d0d0f, metalness: 0, roughness: 0.82 }),
    alloy: new THREE.MeshStandardMaterial({ color: 0xe4e7ec, metalness: 1, roughness: 0.3 }),
    alloyDark: new THREE.MeshStandardMaterial({ color: 0x24262b, metalness: 1, roughness: 0.3 }),
    alloyGold: new THREE.MeshStandardMaterial({ color: 0xd9a63a, metalness: 1, roughness: 0.24 }),
    disc: new THREE.MeshStandardMaterial({ color: 0x8d9198, metalness: 1, roughness: 0.42 }),
    caliper: new THREE.MeshStandardMaterial({ color: 0xd11a1a, metalness: 0.4, roughness: 0.4 }),
    head: new THREE.MeshStandardMaterial({ color: 0xe6eefc, emissive: 0xcfe0ff, emissiveIntensity: 0.55, metalness: 1, roughness: 0.1 }),
    tail: new THREE.MeshStandardMaterial({ color: 0x5a0606, emissive: 0xff1a12, emissiveIntensity: 1.5, metalness: 0.2, roughness: 0.25 }),
    stripeWhite: new THREE.MeshPhysicalMaterial({ color: 0xf2f2f0, metalness: 0.3, roughness: 0.35, clearcoat: 1, clearcoatRoughness: 0.03 }),
    stripeBlack: new THREE.MeshPhysicalMaterial({ color: 0x0c0c0e, metalness: 0.5, roughness: 0.35, clearcoat: 1, clearcoatRoughness: 0.03 }),
};
