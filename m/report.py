import json,glob,sys,collections
rows=[]
for f in glob.glob(sys.argv[1]+'-*'):
    w=f.rsplit('-',1)[1]
    for l in open(f): rows.append([w]+json.loads(l))
t0=min(r[2] for r in rows); cls={}
for r in rows:
    if r[1]=='W': print('warm-up worker',w if False else r[0],'%.1fs'%(r[3]-r[2])); continue
    c=cls.setdefault((r[4].split('\\')[-1]),dict(w=r[0],start=r[2]-t0,boot=0,body=0,n=0,fb=None,files=0,maxbody=0))
    b,d=r[3]-r[2],r[6]-r[3]
    c['n']+=1; c['boot']+=b; c['body']+=d; c['maxbody']=max(c['maxbody'],d); c['files']+=r[9]-r[7]
    if c['fb'] is None: c['fb']=(b,d,r[8]-r[7],r[9]-r[8])
tot=sum(c['boot']+c['body'] for c in cls.values()); print('sum %.1f'%tot)
print('class worker start share total firstboot firstbody files:firstboot/firstbody/all tests')
byw=collections.defaultdict(list)
for k,c in cls.items(): byw[c['w']].append((c['start'],k))
first={min(v)[1] for v in byw.values()}
for k,c in sorted(cls.items(),key=lambda x:-(x[1]['boot']+x[1]['body']))[:9]:
    print('%-32s w%s @%5.1f %5.1f%% %5.1fs first=%.1f+%.1f files=%d/%d/%d n=%d %s'%(k,c['w'],c['start'],100*(c['boot']+c['body'])/tot,c['boot']+c['body'],c['fb'][0],c['fb'][1],c['fb'][2],c['fb'][3],c['files'],c['n'],'FIRST-ON-WORKER' if k in first else ''))
