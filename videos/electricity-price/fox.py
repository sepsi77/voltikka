"""Build the opening walk as a linked Blender collection. Units in metres."""

import bpy
from math import sin, cos, pi, atan2, sqrt, acos
from pathlib import Path

bpy.ops.wm.read_factory_settings(use_empty=True)
out = Path.cwd() / "out"
out.mkdir(exist_ok=True)
lib = bpy.data.collections.new("Kettu v1")
bpy.context.scene.collection.children.link(lib)


def paint(name, rgb):
    m = bpy.data.materials.new(name)
    m.diffuse_color = (*rgb, 1)
    return m


rust = paint("Copper", (0.72, 0.151, 0.025))
red = paint("Russet", (0.48, 0.072, 0.012))
honey = paint("Gold", (0.97, 0.34, 0.058))
cream = paint("Ivory", (1, 0.865, 0.67))
ink = paint("Soot", (0.032, 0.017, 0.019))
wool = paint("Spruce", (0.015, 0.121, 0.105))
rib = paint("Pine", (0.033, 0.22, 0.166))
glint = paint("Snow", (1, 1, 1))


def joint(name, parent, loc):
    o = bpy.data.objects.new(name, None)
    lib.objects.link(o)
    o.parent = parent
    o.location = loc
    o.empty_display_size = 0.045
    return o


def surface(name, parent, vertices, faces, mat):
    mesh = bpy.data.meshes.new(name)
    mesh.from_pydata(vertices, [], faces)
    mesh.materials.append(mat)
    for poly in mesh.polygons:
        poly.use_smooth = True
    o = bpy.data.objects.new(name, mesh)
    o.parent = parent
    lib.objects.link(o)
    return o


def loft(name, parent, rings, mat, axis="z", steps=28):
    # Elliptical cross sections. A horizontal loft uses radii across and up.
    verts, faces = [], []
    for i, (x, y, z, r, s) in enumerate(rings):
        for j in range(steps):
            a = 2 * pi * j / steps
            u, v = max(0.0001, r) * cos(a), max(0.0001, s) * sin(a)
            verts.append((x + u, y + v, z) if axis == "z" else (x, y + u, z + v))
            if i:
                k = i * steps + j
                h = i * steps + (j + 1) % steps
                faces.append((k - steps, h - steps, h, k))
    o = surface(name, parent, verts, faces, mat)
    sub = o.modifiers.new("Soft edges", "SUBSURF")
    sub.levels = sub.render_levels = 1
    return o


def oval(name, parent, loc, radii, mat):
    x, y, z = loc
    a, b, c = radii
    return loft(
        name,
        parent,
        [
            (x, y, z - c * cos(t * pi / 14), a * sin(t * pi / 14), b * sin(t * pi / 14))
            for t in range(15)
        ],
        mat,
    )


def stroke(name, parent, points, radius, mat):
    curve = bpy.data.curves.new(name, "CURVE")
    curve.dimensions = "3D"
    curve.bevel_depth = radius
    curve.bevel_resolution = 2
    spline = curve.splines.new("POLY")
    spline.points.add(len(points) - 1)
    for p, co in zip(spline.points, points):
        p.co = (*co, 1)
    curve.materials.append(mat)
    o = bpy.data.objects.new(name, curve)
    o.parent = parent
    lib.objects.link(o)
    return o


root = joint("Stride", None, (0, 0, 0))
spine = joint("Spine", root, (0, 0, 0.69))
loft(
    "Coat",
    spine,
    [
        (-0.63, 0, -0.04, 0, 0),
        (-0.55, 0, 0, 0.17, 0.21),
        (-0.4, 0, 0.03, 0.21, 0.25),
        (-0.14, 0, 0.045, 0.175, 0.215),
        (0.15, 0, 0.04, 0.2, 0.255),
        (0.36, 0, 0.06, 0.235, 0.3),
        (0.52, 0, 0.11, 0.19, 0.23),
        (0.58, 0, 0.14, 0, 0),
    ],
    rust,
    "x",
)
oval("Breast", spine, (0.43, 0, 0.085), (0.19, 0.198, 0.277), cream)
oval("Ruff", spine, (0.4, 0, 0.295), (0.195, 0.19, 0.238), rust)
tail = joint("Brush", spine, (-0.46, 0, 0.02))
loft(
    "Plume",
    tail,
    [
        (-0.05, 0, -0.07, 0, 0),
        (-0.08, 0, 0.015, 0.08, 0.085),
        (-0.23, 0, 0.12, 0.17, 0.132),
        (-0.38, 0, 0.29, 0.227, 0.171),
        (-0.45, 0, 0.49, 0.232, 0.16),
        (-0.47, 0, 0.62, 0.16, 0.115),
        (-0.46, 0, 0.72, 0, 0),
    ],
    rust,
)
loft(
    "Tail blaze",
    tail,
    [
        (-0.43, 0, 0.47, 0, 0),
        (-0.46, 0, 0.55, 0.215, 0.148),
        (-0.47, 0, 0.65, 0.188, 0.123),
        (-0.49, 0, 0.76, 0.119, 0.086),
        (-0.43, 0, 0.88, 0.057, 0.05),
        (-0.36, 0, 0.95, 0, 0),
    ],
    cream,
)
for j in range(7):
    x = -0.61 + j * 0.05
    y = -0.137 * sqrt(1 - ((x + 0.46) / 0.218) ** 2)
    loft(
        "Guard hair",
        tail,
        [
            (x - 0.025, y, 0.46 + 0.022 * (j % 3), 0, 0),
            (x, y, 0.56, 0.04, 0.006),
            (x + 0.015, y, 0.6, 0, 0),
        ],
        cream,
    )
head = joint("Look", spine, (0.48, 0, 0.517))
oval("Crown", head, (0, 0, 0.034), (0.232, 0.26, 0.222), rust)
for s in (-1, 1):
    ear = joint("Ear", head, (-0.05, s * 0.149, 0.153))
    loft(
        "Ear rim",
        ear,
        [
            (0, 0, -0.054, 0, 0),
            (0, 0, 0.009, 0.082, 0.126),
            (-0.01, s * 0.048, 0.19, 0.057, 0.089),
            (-0.028, s * 0.119, 0.327, 0, 0),
        ],
        ink,
    )
    loft(
        "Inner ear",
        ear,
        [
            (0.065, s * 0.01, 0.02, 0, 0),
            (0.072, s * 0.021, 0.065, 0.026, 0.091),
            (0.043, s * 0.064, 0.18, 0.022, 0.054),
            (0.003, s * 0.108, 0.282, 0, 0),
        ],
        cream,
    )
    loft(
        "Ear down",
        ear,
        [
            (0.089, s * 0.02, 0.05, 0, 0),
            (0.094, s * 0.04, 0.085, 0.012, 0.051),
            (0.05, s * 0.08, 0.215, 0, 0),
        ],
        red,
    )
    stroke(
        "Brow fur",
        head,
        [
            (0.179, s * 0.162, 0.113),
            (0.199, s * 0.126, 0.128),
            (0.207, s * 0.104, 0.123),
        ],
        0.009,
        honey,
    )
    oval("Cheek", head, (0.082, s * 0.124, -0.051), (0.136, 0.129, 0.095), cream)
    for n in range(3):
        z = -0.113 + 0.052 * n
        loft(
            "Whisker tuft",
            head,
            [
                (-0.092, s * 0.318, z - 0.018, 0, 0),
                (0.021, s * 0.21, z, 0.085, 0.054),
                (0.092, s * 0.15, z + 0.025, 0, 0),
            ],
            cream if n < 2 else rust,
            "x",
        )
    eye = joint("Blink", head, (0.187, s * 0.134, 0.063))
    oval("Lid", eye, (0, 0, 0), (0.042, 0.044, 0.048), ink)
    oval("Amber", eye, (0.022, s * 0.012, -0.003), (0.026, 0.031, 0.036), honey)
    oval("Pupil", eye, (0.037, s * 0.014, 0.002), (0.019, 0.023, 0.033), ink)
    oval("Catchlight", eye, (0.053, s * 0.009, 0.018), (0.009, 0.009, 0.009), glint)
    stroke(
        "Brow",
        head,
        [
            (0.16, s * 0.158, 0.129),
            (0.174, s * 0.131, 0.144),
            (0.187, s * 0.105, 0.143),
        ],
        0.009,
        red,
    )
    stroke(
        "Smile",
        head,
        [
            (0.365, 0, -0.083),
            (0.345, s * 0.022, -0.103),
            (0.319, s * 0.048, -0.116),
            (0.293, s * 0.074, -0.112),
            (0.27, s * 0.096, -0.094),
            (0.251, s * 0.116, -0.074),
        ],
        0.006,
        ink,
    )
loft(
    "Muzzle",
    head,
    [
        (0.093, 0, -0.071, 0, 0),
        (0.18, 0, -0.068, 0.141, 0.099),
        (0.29, 0, -0.066, 0.103, 0.067),
        (0.37, 0, -0.063, 0.051, 0.038),
        (0.38, 0, -0.06, 0, 0),
    ],
    cream,
    "x",
)
loft(
    "Bridge",
    head,
    [
        (0.16, 0, 0.023, 0, 0),
        (0.2, 0, 0.014, 0.086, 0.073),
        (0.315, 0, -0.027, 0.058, 0.037),
        (0.354, 0, -0.039, 0, 0),
    ],
    rust,
    "x",
)
oval("Nose", head, (0.367, 0, -0.046), (0.045, 0.055, 0.041), ink)
oval("Nose shine", head, (0.399, -0.013, -0.025), (0.009, 0.018, 0.006), glint)
collar = joint("Scarf", spine, (0.431, 0, 0.271))
collar.rotation_euler.y = 0.24
oval("Cowl", collar, (0, 0, 0), (0.244, 0.247, 0.113), wool)
for z in (-0.053, 0.053):
    stroke(
        "Welt",
        collar,
        [(0.223 * cos(t * pi / 32), 0.226 * sin(t * pi / 32), z) for t in range(65)],
        0.014,
        rib,
    )
stroke(
    "Knit",
    collar,
    [
        (0.243 * cos(t * pi / 24), 0.248 * sin(t * pi / 24), 0.029 * (-1) ** t)
        for t in range(49)
    ],
    0.008,
    cream,
)
end = joint("Fringe", collar, (0.119, -0.19, 0))
loft(
    "Wool",
    end,
    [
        (0, 0, -0.398, 0, 0),
        (0, 0, -0.384, 0.086, 0.023),
        (0, 0, -0.2, 0.086, 0.028),
        (0, 0, 0, 0.073, 0.038),
        (0, 0, 0.03, 0, 0),
    ],
    wool,
)
for k in range(-4, 5):
    stroke(
        "Tassel",
        end,
        [(k * 0.017, 0, -0.372), (k * 0.019, 0, -0.441 + 0.007 * cos(k))],
        0.008,
        rib,
    )
for z in (-0.135, -0.28):
    for k in range(4):
        a = k * pi / 4
        stroke(
            "Snowflake",
            end,
            [(t * 0.057 * sin(a), -0.029, z + t * 0.057 * cos(a)) for t in (-1, 1)],
            0.006,
            cream,
        )
    for sign in (-1, 1):
        stroke(
            "Rib",
            end,
            [(-0.077, -0.018, z + sign * 0.066), (0.077, -0.018, z + sign * 0.066)],
            0.007,
            rib,
        )


def key(obj, prop, value, frame):
    setattr(obj, prop, value)
    obj.keyframe_insert(data_path=prop, frame=frame)


legs = []
for fore in (False, True):
    for side in (-1, 1):
        hip = joint(
            "Shoulder" if fore else "Hip",
            spine,
            (0.36 if fore else -0.39, side * 0.119, 0),
        )
        knee = joint("Elbow" if fore else "Knee", hip, (0, 0, -0.338))
        foot = joint("Paw", knee, (0, 0, -0.36))
        r = 0.105 if fore else 0.138
        loft(
            "Sleeve",
            hip,
            [
                (0, 0, -0.403, 0, 0),
                (0, 0, -0.344, 0.064, 0.059),
                (0, 0, -0.14, r, 0.092),
                (0, 0, 0, r * 1.15, 0.099),
                (0, 0, 0.15, 0, 0),
            ],
            rust,
        )
        loft(
            "Stocking",
            knee,
            [
                (0, 0, -0.383, 0, 0),
                (0, 0, -0.365, 0.046, 0.044),
                (-0.027 if not fore else 0, 0, -0.22, 0.039, 0.038),
                (0, 0, -0.044, 0.058, 0.054),
                (0, 0, 0.026, 0, 0),
            ],
            ink,
        )
        oval("Mittens", foot, (0.04, 0, -0.012), (0.093, 0.056, 0.046), ink)
        legs.append((fore, side, hip, knee, foot))

# One metre per stride. During stance the paw travels backwards at the speed of the root.
for frame in range(1, 121):
    t = (frame - 1) / 24
    phase = min(t, 3.5)
    angle = phase * 2 * pi
    key(root, "location", (phase, 0, 0), frame)
    h = 0.689 + 0.013 * cos(2 * angle) + 0.004 * sin(5 * t)
    key(spine, "location", (0, 0, h), frame)
    look = max(0, min(1, (t - 3.12) / 0.94))
    look = look * look * (3 - 2 * look)
    key(
        head,
        "rotation_euler",
        (0.135 * look, 0.06 * cos(2 * angle) - 0.14 * look, -0.19 - 1.16 * look),
        frame,
    )
    key(
        tail,
        "rotation_euler",
        (0.13 * sin(4 * t), -0.21 + 0.098 * sin(angle + 0.5) + 0.04 * sin(3 * t), 0),
        frame,
    )
    key(
        end,
        "rotation_euler",
        (-0.19, 0.31 + 0.24 * sin(angle - 0.6) + 0.15 * sin(4 * t), 0),
        frame,
    )
    for eye in (o for o in head.children if o.name.startswith("Blink")):
        key(eye, "scale", (1, 1, 1 - 0.94 * max(0, 1 - abs(frame - 95) / 2)), frame)
    for fore, side, hip, knee, foot in legs:
        u = (phase + (0.5 if side == 1 else 0) + (0.25 if not fore else 0)) % 1
        swing = max(0, (u - 0.56) / 0.44)
        dx = 0.28 - u + swing * swing * (3 - 2 * swing)
        if t > 3.5:
            # Ease the lifted paws onto the ground before the look.
            settle = min(1, (t - 3.5) * 3)
            if u > 0.56:
                dx = dx * (1 - settle) + side * 0.12 * settle
        else:
            settle = 0
        dz = h - 0.057 - 0.115 * sin(pi * swing) ** 2 * (1 - settle)
        bend = acos(
            min(1, (dx * dx + dz * dz - 0.338**2 - 0.36**2) / (2 * 0.338 * 0.36))
        ) * (1 if not fore else -1)
        pitch = -atan2(dx, dz) - atan2(0.36 * sin(bend), 0.338 + 0.36 * cos(bend))
        key(hip, "rotation_euler", (0, pitch, 0), frame)
        key(knee, "rotation_euler", (0, bend, 0), frame)
        key(
            foot,
            "rotation_euler",
            (0, -pitch - bend + 0.24 * sin(2 * pi * swing) * (1 - settle), 0),
            frame,
        )
for o in lib.objects:
    if o.animation_data:
        o.animation_data.action.name = "Walk and look / " + o.name
bpy.context.scene.frame_end = 120
bpy.context.scene.frame_set(1)
bpy.ops.wm.save_as_mainfile(filepath=str(out / "fox-v1.blend"))
