/*
 | The ten cars and the ten drivers.
 |
 | The cars differ a little, on purpose not a lot: a race is decided by the
 | driving and the weapons, not by which car was picked. What does differ
 | plainly is WEIGHT, because that is what decides a collision: the heavier
 | car shoves the lighter one, and the lighter one is the one that spins.
 |
 |   top     metres a second, flat out
 |   engine  m/s² from rest
 |   grip    how well it holds a bend (1.0 is the plain kart)
 |   mass    in karts: the pickup weighs two of them
 */
export const CARS = {
    kart: { name: 'Kart', top: 31.0, engine: 9.5, grip: 1.0, mass: 1.0 },
    buggy: { name: 'Buggy', top: 30.6, engine: 9.2, grip: 0.98, mass: 1.3 },
    mini: { name: 'Mini', top: 30.8, engine: 9.3, grip: 1.0, mass: 1.2 },
    hotrod: { name: 'Hot Rod', top: 31.6, engine: 9.0, grip: 0.93, mass: 1.4 },
    formula: { name: 'Formula', top: 32.0, engine: 9.6, grip: 1.04, mass: 0.8 },
    pikap: { name: 'Monster Pickup', top: 30.0, engine: 8.6, grip: 0.93, mass: 2.0 },
    jip: { name: 'Jeep', top: 30.3, engine: 8.9, grip: 0.96, mass: 1.6 },
    van: { name: 'Van', top: 30.1, engine: 8.7, grip: 0.94, mass: 1.8 },
    atv: { name: 'Quad Bike', top: 30.8, engine: 10.2, grip: 1.0, mass: 0.7 },
    roadster: { name: 'Roadster', top: 31.3, engine: 9.1, grip: 0.96, mass: 1.3 },
};

export const CAR_KEYS = Object.keys(CARS);

export const DRIVERS = {
    singa: 'Lion',
    badak: 'Rhino',
    harimau: 'Tiger',
    buaya: 'Crocodile',
    seladang: 'Gaur',
    jerung: 'Shark',
    helang: 'Eagle',
    serigala: 'Wolf',
    gorila: 'Gorilla',
    beruang: 'Bear',
};

export const DRIVER_KEYS = Object.keys(DRIVERS);

export const PAINTS = ['merah', 'biru', 'emas', 'perak', 'hitam', 'hijau', 'jingga', 'ungu'];

export const PAINT_NAMES = {
    merah: 'Ruby Red',
    biru: 'Cobalt Blue',
    emas: 'Gold',
    perak: 'Silver',
    hitam: 'Charcoal',
    hijau: 'Emerald',
    jingga: 'Lava Orange',
    ungu: 'Royal Purple',
};

/** What a crate can hand out, and how often. */
export const ITEMS = {
    rocket: { name: 'Rocket', weight: 3 },
    homing: { name: 'Homing Missile', weight: 2 },
    shield: { name: 'Shield', weight: 2 },
    boost: { name: 'Nitro', weight: 3 },
    mine: { name: 'Mine', weight: 2 },
};

export const ITEM_KEYS = Object.keys(ITEMS);
