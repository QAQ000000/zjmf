#!/usr/bin/env python3
import os, re, sys

REPLACEMENTS = [
    (r'use\s+think\\Db;', 'use App\\Support\\ThinkDbBridge as Db;'),
    (r'\\think\\Db::', '\\App\\Support\\ThinkDbBridge::'),
    (r'use\s+think\\Controller;', 'use App\\Http\\Controllers\\Controller;'),
    (r'use\s+think\\facade\\Db;', 'use App\\Support\\ThinkDbBridge as Db;'),
    (r'use\s+think\\facade\\Cache;', 'use Illuminate\\Support\\Facades\\Cache;'),
    (r'use\s+think\\facade\\Request;', 'use Illuminate\\Support\\Facades\\Request;'),
    (r'use\s+think\\facade\\Log;', 'use Illuminate\\Support\\Facades\\Log;'),
    (r'use\s+think\\facade\\Env;', 'use Illuminate\\Support\\Env;'),
    (r'use\s+think\\Request;', 'use Illuminate\\Http\\Request;'),
    (r'use\s+think\\Validate;', 'use Illuminate\\Support\\Facades\\Validator;'),
    (r'use\s+app\\common\\logic\\', 'use App\\Services\\Logic\\'),
    (r'use\s+app\\common\\model\\', 'use App\\Models\\'),
]

def transform_php(code: str) -> str:
    for pat, rep in REPLACEMENTS:
        code = re.sub(pat, lambda _, r=rep: r, code)
    return code

if __name__ == '__main__':
    src_dir, dst_dir, ns_from, ns_to = sys.argv[1:5]
    os.makedirs(dst_dir, exist_ok=True)
    count = 0
    for fn in sorted(os.listdir(src_dir)):
        if not fn.endswith('.php'):
            continue
        with open(os.path.join(src_dir, fn), encoding='utf-8', errors='ignore') as f:
            txt = f.read()
        txt = txt.replace(f'namespace {ns_from};', f'namespace {ns_to};')
        txt = transform_php(txt)
        with open(os.path.join(dst_dir, fn), 'w', encoding='utf-8') as f:
            f.write(txt)
        count += 1
    print(f"Transformed {count} files: {src_dir} -> {dst_dir}")
