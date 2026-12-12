#!/usr/bin/env python3
"""Pull recorded WebAuthn responses out of SimpleWebAuthn's tests into JSON.

The vectors are real browser and authenticator output; tests/Fixtures/
simplewebauthn.json is what this writes. SimpleWebAuthn is MIT-licensed
(tests/Fixtures/simplewebauthn.LICENSE.md).

Usage:
    git clone --depth 1 https://github.com/MasterKale/SimpleWebAuthn.git /tmp/swa
    python3 -I bin/data/simplewebauthn-vectors.py /tmp/swa/packages/server/src tests/Fixtures/simplewebauthn.json

Requires: python3, node (to evaluate the TypeScript object literals).

Exit codes:
    0  written
    1  a vector was not found, or node failed
"""
import json, re, subprocess, sys

src, out = sys.argv[1], sys.argv[2]
reg = open(f"{src}/registration/verifyRegistrationResponse.test.ts").read()
auth = open(f"{src}/authentication/verifyAuthenticationResponse.test.ts").read()

def braces(text, start):
    """Text of the {...} that opens at or after start."""
    i = text.index('{', start); depth = 0
    for j in range(i, len(text)):
        if text[j] == '{': depth += 1
        elif text[j] == '}':
            depth -= 1
            if depth == 0: return text[i:j+1]

def const(text, name):
    m = re.search(r'const ' + name + r'(?::[^=]+)? = ', text)
    return braces(text, m.end())

def test_body(text, title):
    i = text.index(f"Deno.test('{title}'")
    return text[i:text.index('Deno.test(', i + 10)]

def inline(text, title):
    body = test_body(text, title)
    resp = braces(body, body.index('response: {'))
    chal = re.search(r"const expectedChallenge = '([^']+)'", body).group(1)
    return resp, json.dumps(chal), 'requireUserVerification: false' not in body

def utf8chal(text, name):
    m = re.search(r'const ' + name + r' = isoBase64URL\.fromUTF8String\(\s*\'([^\']+)\'', text)
    return f"b64u({json.dumps(m.group(1))})"

items = {
  'fido-u2f':      (const(reg, 'attestationFIDOU2F'), utf8chal(reg, 'attestationFIDOU2FChallenge'), False),
  'packed-self':   (const(reg, 'attestationPackedSelf'), utf8chal(reg, 'attestationPackedSelfChallenge'), True),
  'packed-x5c':    (const(reg, 'attestationPackedX5C'), utf8chal(reg, 'attestationPackedX5CChallenge'), False),
  'none':          (const(reg, 'attestationNone'), utf8chal(reg, 'attestationNoneChallenge'), True),
  'none-rsa':      inline(reg, 'should verify None attestation w/RSA public key'),
  'tpm-rsa':       inline(reg, 'should validate TPM RSA response (SHA256)'),
  'android-key':   inline(reg, 'should validate Android-Key response'),
}
js = ["const b64u = s => Buffer.from(s).toString('base64url');", "const out = {};"]
for key, (resp, chal, uv) in items.items():
    js.append(f"out[{json.dumps(key)}] = {{ response: {resp}, challenge: {chal}, uv: {json.dumps(uv)} }};")

js.append("out['assertion'] = { response: " + const(auth, 'assertionResponse') + ", challenge: " + utf8chal(auth, 'assertionChallenge')
          + ", publicKey: 'pQECAyYgASFYIIheFp-u6GvFT2LNGovf3ZrT0iFVBsA_76rRysxRG9A1Ilgg8WGeA6hPmnab0HAViUYVRkwTNcN77QBf_RR0dv3lIvQ', counter: 143 };")
js.append("out['assertion-first-use'] = { response: " + const(auth, 'assertionFirstTimeUsedResponse') + ", challenge: " + utf8chal(auth, 'assertionFirstTimeUsedChallenge')
          + ", publicKey: 'pQECAyYgASFYIGmaxR4mBbukc2QhtW2ldhAAd555r-ljlGQN8MbcTnPPIlgg9CyUlE-0AB2fbzZbNgBvJuRa7r6o2jPphOmtyNPR_kY', counter: 0 };")
js.append("process.stdout.write(JSON.stringify(out, null, 2));")
res = subprocess.run(['node', '-e', '\n'.join(js)], capture_output=True, text=True)
if res.returncode: sys.exit(res.stderr)
open(out, 'w').write(res.stdout + "\n")
print('wrote', len(json.loads(res.stdout)), 'vectors')
