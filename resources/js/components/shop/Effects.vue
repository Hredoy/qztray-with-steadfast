<script lang="ts">
// Module scope: the scene is built once and moved between pages, so the snow does not restart on every visit.
let scene: { canvas: HTMLCanvasElement; start: () => void; stop: () => void } | null = null;
</script>

<script setup lang="ts">
import * as THREE from 'three';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const host = ref<HTMLElement | null>(null);

function dot(): THREE.Texture {
    const c = document.createElement('canvas');
    c.width = c.height = 64;
    const g = c.getContext('2d')!;
    const fill = g.createRadialGradient(32, 32, 2, 32, 32, 30);
    fill.addColorStop(0, 'rgba(255,255,255,1)');
    fill.addColorStop(1, 'rgba(255,255,255,0)');
    g.fillStyle = fill;
    g.fillRect(0, 0, 64, 64);
    return new THREE.CanvasTexture(c);
}

function heart(): THREE.BufferGeometry {
    const s = new THREE.Shape();
    s.moveTo(0, -1);
    s.bezierCurveTo(-1.6, 0.1, -1, 1.2, 0, 0.5);
    s.bezierCurveTo(1, 1.2, 1.6, 0.1, 0, -1);
    return new THREE.ExtrudeGeometry(s, { depth: 0.35, bevelThickness: 0.15, bevelSize: 0.15, bevelSegments: 3 }).center();
}

function build(brand: string) {
    const renderer = new THREE.WebGLRenderer({ alpha: true, antialias: true, powerPreference: 'low-power' });
    renderer.setPixelRatio(Math.min(devicePixelRatio, 1.5));
    const world = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(55, 1, 0.1, 100);
    camera.position.z = 20;

    const flakes = innerWidth < 768 ? 220 : 600;
    const at = new Float32Array(flakes * 3);
    for (let i = 0; i < flakes; i++) at.set([(Math.random() - 0.5) * 46, (Math.random() - 0.5) * 30, (Math.random() - 0.5) * 12], i * 3);
    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.BufferAttribute(at, 3));
    const snow = new THREE.PointsMaterial({ map: dot(), size: 0.32, transparent: true, depthWrite: false });
    world.add(new THREE.Points(geometry, snow));

    world.add(new THREE.AmbientLight(0xffffff, 1.6));
    const sun = new THREE.DirectionalLight(0xffffff, 1.4);
    sun.position.set(4, 6, 8);
    world.add(sun);
    const shape = heart();
    const material = new THREE.MeshStandardMaterial({ color: new THREE.Color(brand), transparent: true, opacity: 0.22, roughness: 0.35 });
    const hearts = Array.from({ length: 7 }, (_, i) => {
        const mesh = new THREE.Mesh(shape, material);
        mesh.position.set((i % 2 ? 1 : -1) * (9 + Math.random() * 8), (Math.random() - 0.5) * 22, -4);
        mesh.scale.setScalar(0.45 + Math.random() * 0.6);
        world.add(mesh);
        return mesh;
    });

    const size = () => {
        renderer.setSize(innerWidth, innerHeight);
        camera.aspect = innerWidth / innerHeight;
        camera.updateProjectionMatrix();
    };

    let frame = 0;
    let last = 0;
    const draw = (now: number) => {
        frame = requestAnimationFrame(draw);
        const dt = Math.min((now - last) / 1000, 0.05);
        last = now;
        // White flakes vanish on a light page, so they turn icy blue there.
        snow.color.set(document.documentElement.classList.contains('dark') ? '#ffffff' : '#8fb8e8');
        for (let i = 0; i < flakes; i++) {
            at[i * 3 + 1] -= dt * (0.7 + (i % 5) * 0.25);
            at[i * 3] += Math.sin(now / 1400 + i) * dt * 0.35;
            if (at[i * 3 + 1] < -15) at[i * 3 + 1] = 15;
        }
        geometry.attributes.position.needsUpdate = true;
        hearts.forEach((h, i) => {
            h.rotation.y = now / 2200 + i;
            h.position.y += Math.sin(now / 1100 + i * 2) * dt * 0.4;
        });
        camera.position.y = -scrollY * 0.002;
        renderer.render(world, camera);
    };

    const canvas = renderer.domElement;
    canvas.setAttribute('aria-hidden', 'true');
    return {
        canvas,
        start: () => {
            size();
            addEventListener('resize', size);
            frame = requestAnimationFrame(draw);
        },
        stop: () => {
            removeEventListener('resize', size);
            cancelAnimationFrame(frame);
        },
    };
}

onMounted(() => {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches || !host.value) return;
    try {
        scene ??= build(getComputedStyle(host.value).getPropertyValue('--brand').trim() || '#c2246b');
    } catch {
        return; // No WebGL: the shop works the same without it.
    }
    host.value.appendChild(scene.canvas);
    scene.start();
});
onBeforeUnmount(() => scene?.stop());
</script>

<template>
    <div ref="host" class="pointer-events-none fixed inset-0 z-20 opacity-90 print:hidden" aria-hidden="true"></div>
</template>
