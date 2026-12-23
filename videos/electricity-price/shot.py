"""Link the same animated master into the opener or the reverse-angle closing shot."""

import bpy
from pathlib import Path
from mathutils import Vector
import sys

closing = "closing" in sys.argv
bpy.ops.wm.read_factory_settings(use_empty=True)
scene = bpy.context.scene
out = Path.cwd() / "out"
name = "closing" if closing else "opening"
with bpy.data.libraries.load(str(out / "fox-v1.blend"), link=True) as (_, dst):
    dst.collections = ["Kettu v1"]
scene.collection.children.link(dst.collections[0])
cam = bpy.data.objects.new("Lens", bpy.data.cameras.new("Lens"))
scene.collection.objects.link(cam)
scene.camera = cam
cam.data.type = "ORTHO"


def pose(frame, centre, direction, width):
    cam.location = Vector(centre) + Vector(direction)
    cam.rotation_euler = (-Vector(direction)).to_track_quat("-Z", "Y").to_euler()
    cam.data.ortho_scale = width
    cam.keyframe_insert(data_path="location", frame=frame)
    cam.keyframe_insert(data_path="rotation_euler", frame=frame)
    cam.data.keyframe_insert(data_path="ortho_scale", frame=frame)


if closing:
    pose(1, (0.82, 0, 0.84), (4, -8, 1), 4.4)
    pose(84, (4.28, 0, 0.84), (4, -8, 1), 4.4)
    pose(120, (4.28, 0, 0.84), (4, -8, 1), 4.4)
else:
    pose(1, (1.5, 0, 0.94), (0, -8, 0.55), 6.15)
    pose(60, (1.5, 0, 0.94), (0, -8, 0.55), 6.15)
    pose(61, (3.1, 0, 0.98), (1, -8, 0.25), 3.98)
    pose(89, (3.1, 0, 0.98), (1, -8, 0.25), 3.98)
    pose(90, (3.82, 0, 1.19), (1, -8, 0.55), 2.15)
    pose(120, (3.82, 0, 1.19), (1, -8, 0.55), 2.15)
for target in (cam, cam.data):
    action = target.animation_data.action
    for fc in (
        action.layers[0].strips[0].channelbag(target.animation_data.action_slot).fcurves
    ):
        for point in fc.keyframe_points:
            point.interpolation = "LINEAR"
scene.render.engine = "BLENDER_WORKBENCH"
scene.display.shading.light = "STUDIO"
scene.display.shading.studio_light = "paint.sl" if closing else "outdoor.sl"
scene.display.shading.color_type = "MATERIAL"
scene.display.shading.show_specular_highlight = False
scene.display.shading.show_cavity = True
scene.display.shading.cavity_type = "WORLD"
scene.display.shading.show_object_outline = False
scene.display.render_aa = "8"
scene.view_settings.view_transform = "Standard"
scene.render.film_transparent = True
scene.render.image_settings.color_mode = "RGBA"
scene.render.resolution_x = 1920
scene.render.resolution_y = 1080
scene.render.resolution_percentage = 100
scene.render.fps = 24
scene.frame_end = 120
scene.render.filepath = "//" + name + "/"
scene.frame_set(1)
bpy.data.libraries[0].filepath = "//fox-v1.blend"
bpy.ops.wm.save_as_mainfile(filepath=str(out / (name + ".blend")), relative_remap=False)
