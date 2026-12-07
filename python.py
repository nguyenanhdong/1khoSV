#!/usr/bin/env python3
"""
Noi cac dong APDU trong dump dai thanh 1 chuoi hex, roi rap vao body OTA.

Cach dung:
    1. Luu cai dump dai (moi dong 1 APDU) vao file apdu_dump.txt
    2. python3 build_ota_payload.py apdu_dump.txt
    3. Script in ra payload (1 dong) + body JSON hoan chinh -> body_out.json

Script CHI noi va rap dinh dang. Viec ma hoa (KIc/KID) do platform lo
vi body da bat "secured": "true".
"""
import sys, json, re

def load_apdus(path):
    apdus = []
    with open(path) as f:
        for ln, raw in enumerate(f, 1):
            s = raw.strip()
            if not s or s.startswith("#"):          # bo dong trong / comment
                continue
            s = re.sub(r"[\s:]", "", s)              # bo space, tab, dau ":"
            if not re.fullmatch(r"[0-9A-Fa-f]+", s):
                sys.exit(f"Dong {ln}: co ky tu khong phai hex -> {raw!r}")
            if len(s) % 2:
                sys.exit(f"Dong {ln}: so ky tu hex le ({len(s)}) -> {raw!r}")
            apdus.append(s.upper())
    return apdus

def check_framing(apdu, idx):
    """Kiem tra so bo khung APDU case 3 (CLA INS P1 P2 Lc + Lc byte data)."""
    b = bytes.fromhex(apdu)
    if len(b) < 5:
        return f"APDU #{idx}: qua ngan ({len(b)} byte), co the thieu data"
    lc = b[4]
    body = len(b) - 5
    if body != lc and body != lc + 2:   # +2 phong truong hop co Le
        return f"APDU #{idx}: Lc={lc} nhung data thuc={body} byte (lech)"
    return None

def main():
    if len(sys.argv) < 2:
        sys.exit("Thieu file. Vi du: python3 build_ota_payload.py apdu_dump.txt")

    apdus = load_apdus(sys.argv[1])
    if not apdus:
        sys.exit("Khong tim thay APDU nao trong file.")

    warnings = [w for w in (check_framing(a, i) for i, a in enumerate(apdus)) if w]
    payload = "".join(apdus)

    print(f"So APDU:        {len(apdus)}")
    print(f"Do dai payload: {len(payload)} hex char = {len(payload)//2} byte")
    print(f"Bat dau: {payload[:24]}...")
    print(f"Ket thuc: ...{payload[-24:]}")
    if warnings:
        print("\n[!] Canh bao khung APDU (kiem tra lai dump):")
        for w in warnings:
            print("    " + w)

    # Rap body OTA. Thay gia tri keys cua ban truoc khi gui that.
    body = {
        "user": "ota_user",
        "pass": "ota_user",
        "type": 11,
        "secured": "true",
        "tar": "000000",
        "data": {
            "kicKey": "<KIc_CUA_BAN>",
            "kidKey": "<KID_CUA_BAN>",
            "kic": 34,
            "kid": 34,
            "msisdn": "51925337973",
            "sender_code": "87054",
            "payload": payload,
            "sim_vendor": "WatchData",
            "cp_id": "test_payload_30102026",
        },
    }
    with open("body_out.json", "w") as f:
        json.dump(body, f, indent=2)
    print("\nDa ghi body day du vao: body_out.json")
    print("Nho dien lai kicKey/kidKey truoc khi gui.")

if __name__ == "__main__":
    main()

