import json
import subprocess
import sys
from datetime import datetime, timezone
from pathlib import PurePosixPath


def git(*args):
    return subprocess.check_output(["git", *args])


def dtx_metadata(blob, name):
    fields = {"N": "long_title", "R": "short_title", "C": "group", "S": "order"}
    metadata = dict(long_title=name, short_title=name, group="", order="0")
    for line in blob.decode("utf-8-sig").splitlines():
        if line.startswith((">", "/")):
            break
        if line and line[0] in fields:
            metadata[fields[line[0]]] = line[1:]
    return metadata


def build_catalog():
    commit = git("rev-parse", "HEAD").decode("ascii").strip()
    catalog = {"commit": commit, "dtx": [], "dtz": []}
    seen = set()
    for record in git("ls-tree", "-r", "-z", commit).split(b"\0"):
        if not record:
            continue
        info, raw_path = record.split(b"\t", 1)
        path = raw_path.decode("utf-8")
        filename = PurePosixPath(path)
        kind = filename.suffix.lower().lstrip(".")
        if kind not in ("dtx", "dtz"):
            continue
        name = filename.name
        mode, _, oid = info.decode("ascii").split()
        if mode not in ("100644", "100755") or any(c in name for c in ',\"\r\n\\'):
            raise ValueError(f"Unsupported catalog file: {path!r}")
        if name.casefold() in seen:
            raise ValueError(f"Duplicate download filename: {name!r}")
        seen.add(name.casefold())

        updated = int(git("log", "-1", "--format=%ct", commit, "--", f":(literal){path}"))
        item = {
            "name": name,
            "path": path,
            "size": int(git("cat-file", "-s", oid)),
            "timestamp": datetime.fromtimestamp(updated, timezone.utc).strftime("%Y%m%d%H%M%S"),
        }
        if kind == "dtx":
            item.update(dtx_metadata(git("cat-file", "blob", oid), name))
        catalog[kind].append(item)

    for kind in ("dtx", "dtz"):
        catalog[kind].sort(key=lambda item: item["name"])
    return catalog


if __name__ == "__main__":
    sys.stdout.buffer.write((json.dumps(build_catalog(), ensure_ascii=False, indent=2) + "\n").encode("utf-8"))
