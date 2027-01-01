import * as THREE from 'three';

/*
 | Round shapes, as finely cut as the device can afford.
 |
 | The cars were drawn for a still picture, where a wheel can have seventy
 | sides. Twelve of them moving on a phone cannot. Every round shape a model
 | asks for comes through here, and setDetail() says how much of the asked-for
 | fineness to give: 1 is the drawing, 0.35 is a phone.
 |
 | Set it before building a model; it is read when a shape is made.
 */
let detail = 1;
let unit = null;

export function setDetail(value) {
    detail = Math.min(Math.max(value, 0.2), 1);
    unit = null;
}

/** A number of sides, scaled, never below what still looks round. */
export function seg(count, least = 3) {
    return Math.max(least, Math.round(count * detail));
}

/** The one sphere every rounded part of a car and a driver is a stretched copy of. */
export function ball() {
    unit ??= new THREE.SphereGeometry(1, seg(44, 12), seg(30, 8));

    return unit;
}

export const sphere = (radius, width = 32, height = 16, ...rest) => new THREE.SphereGeometry(radius, seg(width, 8), seg(height, 6), ...rest);
export const cylinder = (top, bottom, height, radial = 32, ...rest) => new THREE.CylinderGeometry(top, bottom, height, seg(radial, 6), ...rest);
export const cone = (radius, height, radial = 32, ...rest) => new THREE.ConeGeometry(radius, height, seg(radial, 6), ...rest);
export const torus = (radius, tube, radial = 12, tubular = 48, ...rest) => new THREE.TorusGeometry(radius, tube, seg(radial, 5), seg(tubular, 10), ...rest);
export const tube = (path, tubular = 64, radius = 1, radial = 8, closed = false) => new THREE.TubeGeometry(path, seg(tubular, 8), radius, seg(radial, 5), closed);
export const lathe = (points, segments = 12, ...rest) => new THREE.LatheGeometry(points, seg(segments, 12), ...rest);
export const circle = (radius, segments = 32, ...rest) => new THREE.CircleGeometry(radius, seg(segments, 10), ...rest);
export const capsule = (radius, length, cap = 4, radial = 8) => new THREE.CapsuleGeometry(radius, length, seg(cap, 3), seg(radial, 6));
