"""
Keep TheyWorkForYou up to date with the Commons Register of Members' Financial Interests.

scripts/update-commons-regmem runs the download and upload under a lock.
check-for-update decides whether a download is needed. validate-commons reads
the newest local JSON so the shell can record its date after uploading.
"""

from __future__ import annotations

from datetime import date
from pathlib import Path
from urllib.request import urlopen

import typer
from pydantic import BaseModel, Field

from twfy_tools.common.config import config

app = typer.Typer(pretty_exceptions_enable=False)

API = "https://interests-api.parliament.uk/api/v1/Registers"
CHAMBER = "house-of-commons"


class Register(BaseModel):
    published_date: date = Field(alias="publishedDate")


class RegisterResponse(BaseModel):
    items: list[Register] = Field(min_length=1)


def register_directory() -> Path:
    return config.RAWDATA / "scrapedjson" / "universal_format_regmem" / CHAMBER


def last_uploaded() -> date | None:
    marker = config.RAWDATA / "commons-regmem-last-uploaded"
    if not marker.exists():
        return None
    return date.fromisoformat(marker.read_text().strip())


def valid_register(path: Path, expected_date: date) -> bool:
    """
    Check that the file contains Commons members for the expected date.
    """
    from mysoc_validator.models.interests import RegmemRegister

    try:
        data = RegmemRegister.from_path(path)
    except (FileNotFoundError, ValueError):
        return False
    return (
        data.chamber == CHAMBER
        and data.published_date == expected_date
        and bool(data.persons)
    )


@app.command()
def check_for_update() -> None:
    """
    Print the action for the cron script. Assume the API lists newest first.
    """
    with urlopen(f"{API}?Take=1", timeout=10) as response:
        latest = RegisterResponse.model_validate_json(response.read()).items[0]
    published = latest.published_date
    previous = last_uploaded()
    if previous and published < previous:
        raise ValueError("API returned an older register than the last upload")
    if previous == published:
        typer.echo("unchanged")
        return

    # An overnight job or an earlier attempt may already have downloaded it.
    path = register_directory() / f"commons-regmem-{published}.json"
    typer.echo("publish" if valid_register(path, published) else "download")


@app.command()
def validate_commons() -> None:
    """
    Validate the newest local download and print its date for the completion marker.
    """
    # ISO dates sort chronologically. File modification times can change on sync.
    path = max(
        register_directory().glob("commons-regmem-????-??-??.json"), default=None
    )
    if path is None:
        raise ValueError("No Commons register downloaded")
    published = date.fromisoformat(path.stem.removeprefix("commons-regmem-"))
    previous = last_uploaded()
    if previous and published <= previous:
        raise ValueError("No newer register was downloaded")
    if not valid_register(path, published):
        raise ValueError(f"Invalid Commons register: {path}")

    typer.echo(published.isoformat())


if __name__ == "__main__":
    try:
        app()
    except (OSError, ValueError, RuntimeError) as error:
        typer.echo(str(error), err=True)
        raise SystemExit(1) from error
