from __future__ import annotations

from pathlib import Path

from PIL import Image


ROOT = Path(__file__).resolve().parents[1]
ASSET_DIR = ROOT / ".wordpress-org"
SOURCE_PATH = ASSET_DIR / "banner-source.png"
TARGETS = (
    ((772, 250), "banner-772x250.png"),
    ((1544, 500), "banner-1544x500.png"),
)


def render_banner(source: Image.Image, size: tuple[int, int], destination: Path) -> None:
    target_width, target_height = size
    canvas = Image.new("RGB", size, (255, 255, 255))

    scale = min(target_width / source.width, target_height / source.height)
    resized_width = max(1, round(source.width * scale))
    resized_height = max(1, round(source.height * scale))
    resized = source.resize((resized_width, resized_height), Image.Resampling.LANCZOS)

    offset_x = (target_width - resized_width) // 2
    offset_y = (target_height - resized_height) // 2
    canvas.paste(resized, (offset_x, offset_y))
    canvas.save(destination, format="PNG", optimize=True)


def main() -> None:
    if not SOURCE_PATH.exists():
        raise FileNotFoundError(f"Banner source not found: {SOURCE_PATH}")

    source = Image.open(SOURCE_PATH).convert("RGB")
    for size, filename in TARGETS:
        render_banner(source, size, ASSET_DIR / filename)


if __name__ == "__main__":
    main()
