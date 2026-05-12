import win32com.client

IP = "10.10.1.157"
PORT = 4370

try:
    zk = win32com.client.Dispatch("zkemkeeper.ZKEM.1")
    if zk.Connect_Net(IP, PORT):
        print(f"Connected to {IP}")
        
        year = 0
        month = 0
        day = 0
        hour = 0
        minute = 0
        second = 0
        
        # GetDeviceTime returns (bool, year, month, day, hour, minute, second)
        # Note: Parameters are passed by reference in COM, but Python win32com handles returns
        result = zk.GetDeviceTime(1, year, month, day, hour, minute, second)
        
        if result[0]:
            _, y, m, d, h, min, s = result
            print(f"Device Time: {y}-{m}-{d} {h}:{min}:{s}")
        else:
            print("Failed to get time")
            
        zk.Disconnect()
    else:
        print("Connection failed")
except Exception as e:
    print(f"Error: {e}")
