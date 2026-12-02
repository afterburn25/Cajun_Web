#!/usr/bin/env python3
"""Strict filesystem-safe release SemVer shared by build and acceptance tools."""
import re

_PATTERN = re.compile(
    r'(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)'
    r'(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?'
)


def parse_release_version(value):
    if not isinstance(value, str) or not value or len(value) > 64:
        raise ValueError('Invalid release version')
    match = _PATTERN.fullmatch(value)
    if match is None:
        raise ValueError('Invalid release version')
    prerelease = tuple(match.group(4).split('.')) if match.group(4) else ()
    if any(identifier.isdigit() and len(identifier) > 1 and identifier.startswith('0')
           for identifier in prerelease):
        raise ValueError('Invalid release version')
    return (int(match.group(1)), int(match.group(2)), int(match.group(3))), prerelease


def valid_release_version(value):
    try:
        parse_release_version(value)
    except (TypeError, ValueError):
        return False
    return True


def require_release_version(value):
    parse_release_version(value)
    return value


def release_core(value):
    return parse_release_version(value)[0]
