#ifndef __cHash_h
#define __cHash_h 1

#include <string>
using std::string;


class cHash {
public:
	cHash() : idx(0) {};
	cHash(const string &seed) { init(seed.c_str(), seed.size()); };
	cHash(const void *ptr, int size) { init(ptr, size); };
	cHash(const cHash &src) : xx(src.xx), idx(src.idx) {}

	cHash &operator=(const cHash &src){
		if ( &src != this ){
			xx = src.xx; idx = src.idx;
		}
		return *this;
	}

	int size() const { return xx.size(); }
	void reset() { idx = 0; }
	string hash(const string &s);
	string unhash(const string &s);

private:
	void init(const void *ptr, int size);
public:
	string xx;
	int idx;
};// class cHash


#endif // __cHash_h
