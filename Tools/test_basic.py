import sys
with open('test_output.txt', 'w') as f:
    f.write(f"Python: {sys.version}\n")
    try:
        from zk import ZK
        f.write("pyzk: OK\n")
    except Exception as e:
        f.write(f"pyzk ERROR: {e}\n")
    try:
        import csv
        f.write("csv: OK\n")
    except Exception as e:
        f.write(f"csv ERROR: {e}\n")
    f.write("DONE\n")
