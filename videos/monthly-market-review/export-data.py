"""Collects the figures of one review edition into market-review/editions/<month>/video/data.js for the scenes.

Usage: python3 -I videos/monthly-market-review/export-data.py 2026-10 (from any folder; reads are read-only)
Sources: market-review/editions/<month>/*.json (the frozen draft figures) and the frozen chart data
of the site page (laravel/resources/market-reviews/<month>/kuva-*.json, read only), so that the video
charts show the same data. The price index comes from kuva-3 (the scenes stopped reading a separate
SQLite index series in November 2026), so no database is needed.
"""
import json
import os
import sys

month = sys.argv[1]
root = os.path.join(os.path.dirname(os.path.abspath(__file__)), "../../")
proto = root + f"market-review/editions/{month}/"
m = json.load(open(proto + f"metrics-{month}.json"))
d = json.load(open(proto + f"drivers-{month}.json"))
y, mo = map(int, month.split("-"))
next_month = f"{y + mo // 12}-{mo % 12 + 1:02d}"  # the consumer files carry the forecast month
o = json.load(open(proto + f"consumer-outlook-{next_month}.json"))

groups = {}
for code, g in o["groups"].items():
    groups[code] = {
        "monthly": [[k, v["spot_eur_mean"], v["fixed_eur_mean"], v["kwh_mean"]] for k, v in g["monthly"].items()],
        "winter": g["seasons"]["winter"],
        "rest": g["seasons"]["rest"],
        "bad_january": g["bad_january"],
        "worst_week": g["worst_week"],
    }

site_dir = root + f"laravel/resources/market-reviews/{month}/"
site = {f"kuva{n}": json.load(open(site_dir + f"kuva-{n}.json")) for n in (1, 2, 3)}

out = {
    "month": month,
    "spot": {k: m["spot"][k] for k in ["mean_c_kwh_vat", "daily_means_c_kwh_vat", "dearest_day"]},
    "spot_prev": m["spot_prev_month"]["mean_c_kwh_vat"],
    "spot_last_year": m["spot_same_month_last_year"]["mean_c_kwh_vat"],
    "wind_daily_gwh": d["wind"]["daily_gwh"],
    "wind": {k: d["wind"][month][k] for k in ["production_twh", "capacity_mw_month_end"]},
    "temp_daily_anomaly": d["temperature"][month]["daily_anomaly_c"],
    "nuclear_availability": d["nuclear"][month]["availability_pct"],
    "neighbours_vat0": d["neighbour_prices"][month]["mean_c_kwh_vat0"],
    "hydro": d["nordic_hydro_norway"][month],
    "gas": {"now": d["gas_storage"][month]["eu_full_pct"], "last_year": d["gas_storage"][f"{y - 1}-{mo:02d}"]["eu_full_pct"]},
    "groups": groups,
    "site": site,
}
target = proto + "video/data.js"
open(target, "w").write("// Made by export-data.py. Do not edit.\nwindow.DATA = " + json.dumps(out, ensure_ascii=False) + ";\n")
print(target)
