"""Join TableFlow CSV runs to Chrome HAR captures without altering the inputs."""
import argparse
import csv
import json
from collections import defaultdict
from datetime import datetime, timezone
from decimal import Decimal
from pathlib import Path
from statistics import median, quantiles
from urllib.parse import urlsplit

TEMPLATE = Path(__file__).with_name("templates") / "runs.csv"
EPOCH = datetime(1970, 1, 1, tzinfo=timezone.utc)
OBSERVATION_PATHS = {
    "reload": "/benchmark/reload.php",
    "fetch": "/api/customer/tables.php",
    "long_polling": "/api/staff/table-events.php",
}
METRICS = (
    "har_request_count", "transferred_bytes", "doc_or_snapshot_ttfb_ms",
    "event_ttfb_raw_ms", "hold_ms", "server_react_ms", "connect_ms", "update_total_ms",
    "dom_ms", "mutation_records", "nodes_added", "nodes_removed",
    "cards_kept", "document_replaced", "ui_state_kept", "detect_ms", "timeouts",
    "inflight_at_end",
)
PHASES = ("trial", "warmup", "measure")


def read_csv(path, header):
    with path.open(encoding="utf-8-sig", newline="") as file:
        rows = csv.reader(file)
        if next(rows, []) != header:
            raise ValueError(f"{path.name}: header khác mẫu 47 cột")
        for line, values in enumerate(rows, 2):
            if len(values) != len(header):
                raise ValueError(f"{path.name}:{line}: có {len(values)} cột")
            yield dict(zip(header, values))


def write_csv(path, fields, rows):
    with path.open("w", encoding="utf-8-sig", newline="") as file:
        writer = csv.DictWriter(file, fields)
        writer.writeheader()
        writer.writerows(rows)


def capture_entries(path):
    with path.open(encoding="utf-8-sig") as file:
        entries = json.load(file)["log"]["entries"]
    for entry in entries:
        duration = Decimal(str(entry["time"]))
        iso = entry["startedDateTime"].replace("Z", "+00:00")
        elapsed = datetime.fromisoformat(iso) - EPOCH
        start = (elapsed.days * 86400 + elapsed.seconds) * 1000 + Decimal(elapsed.microseconds) / 1000
        response = entry["response"]
        status = response["status"]
        size = response.get("_transferSize")
        cache = status != 304 and (
            entry.get("_fromCache") in {"disk", "memory"}
            or status > 0 and size == 0
        )
        if status > 0 and duration >= 0 and not cache:
            url = urlsplit(entry["request"]["url"])
            yield (start + duration, start, entry["request"]["method"],
                   url.path, url.query, status, size)


def match_capture(row, entries):
    start, end = Decimal(row["start_epoch_ms"]), Decimal(row["end_epoch_ms"])
    if not start.is_finite() or not end.is_finite() or end < start:
        raise ValueError(f"{row['run_id']}: khoảng thời gian không hợp lệ")
    primary = OBSERVATION_PATHS[row["method"]]
    matches = [entry for entry in entries if start <= entry[0] <= end]
    if not any(entry[2] == "GET" and entry[3].endswith(primary) for entry in matches):
        return None
    return sorted(matches)


def reconcile(input_dir, output_dir):
    if input_dir.resolve() == output_dir.resolve():
        raise ValueError("Dùng thư mục đầu ra riêng để giữ nguyên tệp gốc.")
    with TEMPLATE.open(encoding="utf-8-sig", newline="") as file:
        header = next(csv.reader(file))
    occurrences = defaultdict(list)
    for path in sorted(input_dir.glob("*.csv")):
        for row in read_csv(path, header):
            if not row["run_id"] or row["phase"] not in PHASES:
                raise ValueError(f"{path.name}: thiếu run_id hoặc phase không hợp lệ")
            occurrences[row["run_id"]].append((path, row))
    if not occurrences:
        raise ValueError("Không tìm thấy CSV chứa lượt đo.")
    output_dir.mkdir(parents=True, exist_ok=True)
    derived = {"har_request_count", "transferred_bytes", "evidence_file"}
    parsed_hars = {}
    results, checks = [], []
    for run_id, copies in occurrences.items():
        row = copies[0][1].copy()
        for field in derived:
            row[field] = "NA"
        conflicts = any(
            any(other[key] != row[key] for key in header if key not in derived)
            for _, other in copies[1:]
        )
        candidate_paths = set()
        for path, original in copies:
            candidate_paths.add(path.with_suffix(".har"))
            if original["evidence_file"] not in ("", "NA"):
                candidate_paths.add(input_dir / Path(original["evidence_file"]).name)
        matched = {}
        for path in sorted(candidate_paths):
            if path.is_file():
                if path not in parsed_hars:
                    parsed_hars[path] = list(capture_entries(path))
                match = match_capture(row, parsed_hars[path])
                if match:
                    matched[path] = match
        file = next(iter(matched), None)
        matches = matched.get(file, [])
        status = "VERIFIED"
        if conflicts:
            status = "CONFLICTING_CSV"
        elif not matches:
            status = "MISSING_HAR_WINDOW"
        elif any(value != matches for value in matched.values()):
            status = "CONFLICTING_HAR"
        elif any(entry[-1] is None or entry[-1] <= 0 for entry in matches):
            status = "MISSING_TRANSFER_SIZE"
            row.update(evidence_file=file.name, har_request_count=str(len(matches)))
        else:
            row.update(evidence_file=file.name, har_request_count=str(len(matches)),
                       transferred_bytes=str(sum(entry[-1] for entry in matches)))
        har_count = row["har_request_count"]
        delta = (int(har_count) - int(row["request_count"])
                 if har_count.isdecimal() and row["request_count"].isdecimal() else "NA")
        checks.append(dict(run_id=run_id, phase=row["phase"], group=row["group"],
                           method=row["method"], valid=row["valid"], csv_copies=len(copies),
                           csv_files=" | ".join(sorted({path.name for path, _ in copies})),
                           har_candidates=" | ".join(path.name for path in sorted(candidate_paths)),
                           status=status, request_count=row["request_count"],
                           har_request_count=har_count, har_minus_core=delta,
                           transferred_bytes=row["transferred_bytes"], evidence_file=row["evidence_file"]))
        results.append(row)
    results.sort(key=lambda row: (row["timestamp_utc"], row["run_id"]))
    for phase in PHASES:
        write_csv(output_dir / f"{phase}.csv", header,
                  (row for row in results if row["phase"] == phase))
    write_csv(output_dir / "har-audit.csv", list(checks[0]), checks)
    write_csv(output_dir / "chapter-4.csv",
              ("commit_hash", "group", "method", "metric", "n", "median", "iqr", "min", "max"),
              official_summary(results, {item["run_id"] for item in checks if item["status"] == "VERIFIED"}))
    return len(results), sum(item["status"] == "VERIFIED" for item in checks)


def official_summary(rows, verified):
    series = defaultdict(list)
    for row in rows:
        if row["phase"] != "measure" or row["valid"] != "1" or row["run_id"] not in verified:
            continue
        for metric in METRICS:
            if row[metric] not in ("", "NA"):
                key = (row["commit_hash"], row["group"], row["method"], metric)
                series[key].append(float(row[metric]))
    for (commit, group, method, metric), values in sorted(series.items()):
        iqr = "NA"
        if len(values) >= 2:
            q1, _, q3 = quantiles(values, n=4, method="inclusive")
            iqr = q3 - q1
        yield dict(commit_hash=commit, group=group, method=method, metric=metric,
                   n=len(values), median=median(values), iqr=iqr, min=min(values), max=max(values))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("input_dir", type=Path, help="Thư mục CSV/HAR gốc. Đặt cả hai tệp cùng tên gốc.")
    parser.add_argument("output_dir", type=Path, help="Thư mục riêng cho CSV đã ghép và bảng đối chiếu.")
    args = parser.parse_args()
    try:
        total, verified = reconcile(args.input_dir, args.output_dir)
    except (ValueError, KeyError, OSError, ArithmeticError, TypeError) as error:
        parser.exit(1, f"{error}\n")
    print(f"HAR: {verified}/{total} lượt đã ghép. Xem har-audit.csv để rà soát trường hợp còn thiếu.")


if __name__ == "__main__":
    main()
