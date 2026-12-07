#!/usr/bin/env python3
"""Populate a fresh, local SQLite benchmark database. Never use real records."""
import argparse
import json
import os
from pathlib import Path
import re
import sqlite3

parser = argparse.ArgumentParser()
parser.add_argument("database", type=Path)
parser.add_argument("--accounts", type=int, choices=(100_000, 300_000), default=100_000)
parser.add_argument("--messages", action="store_true", help="Seed three messages per historical order")
args = parser.parse_args()
db = args.database
if not db.is_absolute() or not db.name.startswith("tabo-load-") or db.suffix != ".sqlite" or db.is_symlink():
    parser.error("expected absolute path to a fresh tabo-load-*.sqlite database")
seed_hash = os.environ.get("TABO_BENCH_HASH", "")
if not re.fullmatch(r"\$argon2id\$v=19\$m=65536,t=4,p=1\$[+/A-Za-z0-9]+\$[+/A-Za-z0-9]+", seed_hash):
    parser.error("set TABO_BENCH_HASH to an Argon2id hash of a generated test-only password")

users = args.accounts
sellers, orders, items_per_shop = users * 12 // 1000, users * 12 // 10, 24
time = "2026-12-07 12:00:00"
with sqlite3.connect(db.resolve().as_uri() + "?mode=rw", uri=True) as c:
    c.execute("PRAGMA foreign_keys=ON")
    for table in ("users", "shops", "menu_items", "orders", "customer_profiles"):
        if c.execute(f"SELECT EXISTS(SELECT 1 FROM {table})").fetchone()[0]:
            raise SystemExit("refusing nonempty database")
    c.executemany(
        "INSERT INTO users(id,name,email,password,email_verified_at,role,is_admin,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)",
        ((i, f"Fixture user {i:06d}", f"fixture-{i:06d}@example.test", seed_hash, time,
          "admin" if i == 1 else "store" if i <= sellers + 1 else "customer",
          int(i == 1), time, time) for i in range(1, users + 1))
    )
    c.executemany(
        "INSERT INTO shops(id,owner_id,name,description,status,is_open,offers_pickup,offers_delivery,delivery_fee_cents,onboarded_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
        ((s,s+1,f"Fixture Market {s:04d}","Synthetic inventory for benchmarking only.",
          "suspended" if s % 43 == 0 else "approved", int(s % 29 != 0),1,int(s % 3 == 0),
          2500 if s % 3 == 0 else 0,time,time,time) for s in range(1,sellers+1))
    )
    c.executemany(
        "INSERT INTO menu_items(id,shop_id,name,description,price_cents,is_available,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)",
        (((s-1)*items_per_shop+i,s,f"{'Featured' if i%7==0 else 'Market'} product {i:02d}",
          "Synthetic dish and product description. " * 3,4300+i*125,int(i!=24),time,time)
         for s in range(1,sellers+1) for i in range(1,items_per_shop+1))
    )
    c.executemany(
        "INSERT INTO customer_profiles(customer_id,name,phone,payment_preference,created_at,updated_at) VALUES (?,?,?,?,?,?)",
        ((i,f"Fixture buyer {i:06d}","00000000000","cash",time,time) for i in range(sellers+2,users+1))
    )
    c.executemany(
        "INSERT INTO orders(id,buyer_id,shop_id,request_id,request_hash,shop_name,method,status,subtotal_cents,delivery_fee_cents,total_cents,phone,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
        ((i,sellers+2+(i %(users-sellers-1)),1 if i%5==0 else 1+(i%sellers),
          f"00000000-0000-4000-8000-{i:012d}","0"*64,
          f"Fixture Market {(1 if i%5==0 else 1+(i%sellers)):04d}","pickup",
          "placed" if i%5==0 else "completed",4425,0,4425,"00000000000",time,time) for i in range(1,orders+1))
    )
    c.executemany(
        "INSERT INTO order_items(order_id,menu_item_id,item_name,unit_price_cents,quantity) VALUES (?,?,?,?,?)",
        ((i,((0 if i%5==0 else i%sellers)*items_per_shop+1),"Market product 01",4425,1)
         for i in range(1,orders+1))
    )
    if args.messages:
        c.executemany(
            "INSERT INTO order_messages(order_id,sender_id,body,created_at) VALUES (?,?,?,?)",
            ((i, (sellers+2+(i % (users-sellers-1))) if j != 1 else (2 if i%5==0 else 2+(i%sellers)),
              f"Synthetic order message {j+1} for order {i}.", time)
             for i in range(1, orders+1) for j in range(3))
        )
    if c.execute("PRAGMA foreign_key_check").fetchone():
        raise SystemExit("fixture integrity failed")
    assert c.execute("SELECT COUNT(*) FROM users").fetchone()[0] == users
    assert c.execute("SELECT COUNT(*) FROM orders").fetchone()[0] == orders
    c.execute("ANALYZE")
    print(json.dumps({"accounts":users,"stores":sellers,"products":sellers*items_per_shop,"historical_orders":orders,"messages":orders*3 if args.messages else 0}))
