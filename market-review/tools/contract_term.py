"""Spot cost over a 24-36-month contract period, for comparison with long fixed contracts.

Usage: python3 -I contract_term.py <sqlite> <consumer-inputs.json> <consumer-outlook.json> <group> <margin c/kWh> <fee EUR/kk>

Year 1 is the consumer_outlook.py monthly spot cost (typical contract). For each month the
consumption-weighted spot premium over that month's future (incl. VAT) is kept, and years 2 and 3
apply it to the later futures on the inputs' trade date (EEX FI Base): a month in quarter Q of year
1 scales by Q(next year) / Q(this year); a quarter already in delivery (no quarter settlement)
uses the mean of the window's month levels in that quarter. The last quarter of the
second year is implied from the year future (4 x Y - the other three quarters). Year 3 = year 2
scaled by the year future after it. Fixed contracts keep one price, so compare with their normal
price per year from the engine rows (consumer-rows CSV).
"""

import json
import sqlite3
import sys

TAX = 2.918


def main():
    db = sqlite3.connect(f"file:{sys.argv[1]}?mode=ro", uri=True)
    inp, out, grp = json.load(open(sys.argv[2])), json.load(open(sys.argv[3])), sys.argv[4]
    margin, fee = float(sys.argv[5]), float(sys.argv[6])
    trade = inp["trade_date"]
    vat = inp["vat"]
    typical = out["typical_contracts"]
    t_margin, t_fee = typical["spot_margin_c_kwh"], typical["spot_monthly_fee_eur"]

    settle = {(code, mat): price for code, mat, price in db.execute(
        "select short_code, maturity, settlement_price from electricity_futures_eod_prices where area='FI' and trade_date=?", (trade,))}

    def quarter(y, q):  # EUR/MWh; the last quarter of a year can be implied from the year future
        v = settle.get(("FNBQ", f"{y}{(q - 1) * 3 + 1:02d}"))
        if v is None and q == 4 and ("FNBY", f"{y}01") in settle:
            others = [settle.get(("FNBQ", f"{y}{m:02d}")) for m in (1, 4, 7)]
            if None not in others:
                v = 4 * settle[("FNBY", f"{y}01")] - sum(others)
        return v

    f1 = {m: v["future_c_kwh_vat0"] for m, v in next(iter(inp["forward"].values()))["months"].items()}
    years = [0.0, 0.0, 0.0]
    for m, v in out["groups"][grp]["monthly"].items():
        y, mo = int(m[:4]), int(m[5:])
        q = (mo - 1) // 3 + 1
        # Year-1 level of the quarter (EUR/MWh). A quarter in delivery has no quarter settlement
        # (EEX lists the coming quarters only), so it falls back to the mean of the window's own
        # month levels in that quarter (December 2026 alone on 30.11.2026).
        base = quarter(y, q)
        if base is None:
            same_q = [f1[k] for k in f1 if int(k[:4]) == y and (int(k[5:]) - 1) // 3 + 1 == q]
            base = sum(same_q) / len(same_q) * 10
        later = quarter(y + 1, q)
        if later is None:
            sys.exit(f"no quarter level Q{q}/{y + 1} on {trade}")
        ratio2 = later / base
        nxt = settle.get(("FNBY", f"{y + 2}01")), settle.get(("FNBY", f"{y + 1}01"))
        ratio3 = ratio2 * (nxt[0] / nxt[1])
        kwh = v["kwh_mean"]
        weighted = (v["spot_eur_mean"] - t_fee) / kwh * 100 - t_margin - TAX
        premium = weighted - f1[m] * vat
        for i, fut in enumerate((f1[m], f1[m] * ratio2, f1[m] * ratio3)):
            years[i] += kwh * (fut * vat + premium + margin + TAX) / 100 + fee
    print(grp, trade, "spot EUR per year incl. electricity tax:", [round(y) for y in years])


if __name__ == "__main__":
    main()
