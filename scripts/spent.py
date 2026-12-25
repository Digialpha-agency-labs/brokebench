#!/usr/bin/env python3
"""
What the runs have cost, from the event logs of the command line tool.

  spent.py <folder with runs>                          prints the dollars of all runs so far
  spent.py <folder with runs> <run> <model> <level>    writes run.json into the run; exit code 1 if the last request failed
"""
import glob
import json
import re
import sys
from collections import Counter


def read_events(path):
    """The result event, the state of the rate limits, and how often each tool was used."""
    result, limits, tools = {}, None, Counter()
    for line in open(path, errors='replace'):
        try:
            event = json.loads(line)
        except ValueError:
            continue
        kind = event.get('type')
        if kind == 'result':
            result = event
        elif kind == 'rate_limit_event':
            windows = event['rate_limit_info'].get('unifiedWindows') or {}
            limits = {name: window.get('utilization') for name, window in windows.items()}
        elif kind == 'assistant':
            tools.update(block['name'] for block in event['message']['content'] if block.get('type') == 'tool_use')
    return result, limits, dict(tools)


def describe_step(run, path):
    number = re.search(r'-(\d+)\.jsonl', path)[1]
    result, limits, tools = read_events(path)
    exit_code, seconds = open(f'{run}/exit-{number}').read().split()
    usage = result.get('modelUsage') or {}
    return {
        'step': int(number),
        'result': result.get('subtype', 'NO RESULT EVENT'),
        'is_error': result.get('is_error', True),
        'usd': result.get('total_cost_usd') or 0,
        'seconds': int(seconds),
        'exit': int(exit_code),
        'turns': result.get('num_turns'),
        'models': sorted(usage),
        'output_tokens': sum(model.get('outputTokens', 0) for model in usage.values()),
        'tools': tools,
        'denied': len(result.get('permission_denials') or []),
        'limits': limits,
        'last_words': result.get('result'),
    }


def dollars_so_far(folder):
    return sum(read_events(path)[0].get('total_cost_usd') or 0 for path in glob.glob(f'{folder}/*/events*.jsonl'))


def write_run(run, model, level):
    steps = [describe_step(run, path) for path in sorted(glob.glob(f'{run}/events-*.jsonl'))]
    summary = {
        'model': model,
        'level': level,
        'usd': sum(step['usd'] for step in steps),
        'seconds': sum(step['seconds'] for step in steps),
        'steps': steps,
    }
    with open(f'{run}/run.json', 'w') as file:
        json.dump(summary, file, indent=1, ensure_ascii=False)
    return steps[-1]


if len(sys.argv) == 2:
    print(dollars_so_far(sys.argv[1]))
else:
    run, model, level = sys.argv[2:]
    last = write_run(run, model, level)
    print(run.split('/')[-1], last['step'], last['result'], round(last['usd'], 3), last['seconds'], last['limits'])
    sys.exit(1 if last['is_error'] or last['exit'] else 0)
