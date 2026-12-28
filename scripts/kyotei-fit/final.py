import sys
sys.argv=['x','29991231']
src=open('fit.py').read().split("print('train'")[0]
exec(src)
train=rows
LR, NATR = lane_rates(train); LRC,_=lane_rates(train,'c')
X,y=build(train); w=fit(X,y,10); n1=NAMES[:]
X2,_=build(train,True); w2=fit(X2,y,10); n2=NAMES[:]
import json
print(json.dumps({'n':len(train),'natr':[round(x,4) for x in NATR[1:]],'morning':dict(zip(n1,[round(float(v),4) for v in w])),'pre':dict(zip(n2,[round(float(v),4) for v in w2]))},ensure_ascii=False))
